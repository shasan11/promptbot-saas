<?php

namespace App\Http\Controllers\Connections;

use App\Enums\TenantStatus;
use App\Http\Controllers\Controller;
use App\Models\Connections\OAuthAuthorizationState;
use App\Models\Tenant;
use App\Services\Connections\ConnectionAuditService;
use App\Services\Connections\OAuth\OAuthTokenException;
use App\Services\Connections\OAuth\OAuthTokenService;
use App\Services\Connections\OAuthStateService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use InvalidArgumentException;

/**
 * The single OAuth redirect URI for every workspace (APP_URL +
 * /connections/oauth/callback). Providers accept only exact redirect URIs,
 * and each workspace has its own domain, so they all return here.
 *
 * The state starts with the workspace ID. This controller opens that
 * workspace, checks and uses up the state, exchanges the code for tokens,
 * then sends the browser back to the workspace with ?oauth=connected or
 * ?oauth=failed. Error details go on the connection and its audit log, not
 * in the URL.
 */
class OAuthCallbackController extends Controller
{
    public function __invoke(Request $request, OAuthStateService $states, OAuthTokenService $tokens, ConnectionAuditService $audit): RedirectResponse|Response
    {
        $stateValue = (string) $request->query('state', '');
        $tenantId = OAuthStateService::tenantIdFromState($stateValue);
        $tenant = $tenantId ? Tenant::query()->find($tenantId) : null;

        if (! $tenant || $tenant->status !== TenantStatus::Active) {
            return $this->invalid();
        }

        tenancy()->initialize($tenant);

        try {
            try {
                $state = $states->consume($stateValue);
            } catch (InvalidArgumentException) {
                return redirect()->away($this->workspaceUrl($tenant, '/connections', 'failed', 'expired'));
            }

            $connection = $state->connection;
            $providerError = $request->query('error');

            if (is_string($providerError) && $providerError !== '') {
                $description = mb_substr((string) $request->query('error_description', $providerError), 0, 300);
                $this->recordFailure($state, $audit, $providerError, $description);

                return redirect()->away($this->workspaceUrl($tenant, $state->redirect_path, 'failed', $providerError === 'access_denied' ? 'denied' : 'provider'));
            }

            $code = $request->query('code');

            if (! is_string($code) || $code === '' || strlen($code) > 2048) {
                $this->recordFailure($state, $audit, 'missing_code', 'The provider did not return an authorization code.');

                return redirect()->away($this->workspaceUrl($tenant, $state->redirect_path, 'failed', 'provider'));
            }

            try {
                $tokens->complete($state, $code);
            } catch (OAuthTokenException $exception) {
                $this->recordFailure($state, $audit, $exception->providerError, $exception->getMessage());

                return redirect()->away($this->workspaceUrl($tenant, $state->redirect_path, 'failed', 'exchange'));
            }

            return redirect()->away($this->workspaceUrl($tenant, $state->redirect_path, 'connected'));
        } finally {
            tenancy()->end();
        }
    }

    private function recordFailure(OAuthAuthorizationState $state, ConnectionAuditService $audit, string $error, string $description): void
    {
        $connection = $state->connection;

        $audit->record('oauth.authorization_failed', $connection, $state->actor, status: 'failed', message: $description, context: [
            'provider_error' => mb_substr($error, 0, 100),
            'integration_key' => $state->integration?->key,
        ], level: 'warning');

        $connection?->forceFill([
            'last_error_at' => now(),
            'last_error_code' => 'OAUTH_FAILED',
            'last_error_message' => 'Sign-in did not finish: '.$description,
        ])->save();
    }

    private function workspaceUrl(Tenant $tenant, ?string $path, string $result, ?string $reason = null): string
    {
        $domain = $tenant->domains()->where('is_primary', true)->first()?->domain ?? $tenant->domains()->first()?->domain;
        $scheme = parse_url((string) config('app.url'), PHP_URL_SCHEME) ?: 'https';
        $path = $path && str_starts_with($path, '/') && ! str_starts_with($path, '//') ? $path : '/connections';
        $query = http_build_query(array_filter(['oauth' => $result, 'reason' => $reason]));

        return "{$scheme}://{$domain}{$path}".(str_contains($path, '?') ? '&' : '?').$query;
    }

    private function invalid(): Response
    {
        return response('This sign-in link is invalid or has expired. Go back to PromptBot and start again.', 400)
            ->header('Content-Type', 'text/plain; charset=UTF-8');
    }
}
