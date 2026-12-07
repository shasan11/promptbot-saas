<?php

namespace App\Http\Controllers\Tenant\Admin\Connections;

use App\Enums\Connections\AuthenticationType;
use App\Http\Controllers\Controller;
use App\Models\Connections\Connection;
use App\Services\Connections\ConnectionAuditService;
use App\Services\Connections\ConnectorManager;
use App\Services\Connections\OAuth\OAuthTokenException;
use App\Services\Connections\OAuth\OAuthTokenService;
use App\Services\Connections\OAuthStateService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Starts the OAuth sign-in for a saved connection: records a single-use
 * state and sends the browser to the provider. The provider returns to the
 * platform-wide callback (OAuthCallbackController), not to this workspace.
 */
class OAuthAuthorizationController extends Controller
{
    public function start(Request $request, OAuthStateService $states, OAuthTokenService $tokens, ConnectorManager $connectors, ConnectionAuditService $audit): Response|RedirectResponse
    {
        abort_unless(
            $request->user('tenant')?->can('connections.create') || $request->user('tenant')?->can('connections.update'),
            403
        );

        $data = $request->validate([
            'connection_id' => ['required', 'integer', 'exists:connections,id'],
            'scopes' => ['nullable', 'array'],
            'scopes.*' => ['string', 'max:255'],
            'redirect_path' => ['nullable', 'string', 'max:500'],
        ]);

        $connection = Connection::query()->with('integration')->findOrFail($data['connection_id']);
        $integration = $connection->integration;

        if (! $integration || ! $connectors->isAvailable($integration)) {
            return back()->withErrors(['connection_id' => ($integration?->name ?? 'This app').' is coming soon and cannot be connected yet.']);
        }

        if ($connection->auth_type !== AuthenticationType::OAuth2) {
            return back()->withErrors(['connection_id' => 'This connection does not sign in with OAuth.']);
        }

        if (! $tokens->isConfigured($integration)) {
            return back()->withErrors(['connection_id' => "No OAuth app is set up for {$integration->name}. Ask the platform admin to add one, or enter your own in Connection settings."]);
        }

        try {
            $authorization = $states->create(
                $integration,
                $connection,
                $request->user('tenant'),
                $request,
                $data['scopes'] ?? [],
                $data['redirect_path'] ?? route('tenant.admin.connections.show', $connection, false),
            );
            $url = $tokens->authorizationUrl($integration, $authorization);
        } catch (InvalidArgumentException $exception) {
            $field = str_contains(strtolower($exception->getMessage()), 'redirect') ? 'redirect_path' : 'scopes';

            return back()->withErrors([$field => $exception->getMessage()])->withInput();
        } catch (OAuthTokenException $exception) {
            return back()->withErrors(['connection_id' => $exception->getMessage()]);
        }

        $audit->record('oauth.authorization_started', $connection, $request->user('tenant'), message: 'OAuth sign-in started.', context: [
            'integration_key' => $integration->key,
            'provider' => $integration->provider,
            'scopes' => $authorization['scopes'],
            'redirect_path' => $authorization['redirect_path'],
            'pkce' => $authorization['code_challenge_method'],
        ]);

        // A full-page visit: the provider's sign-in page is on another site.
        return Inertia::location($url);
    }
}
