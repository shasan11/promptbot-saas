<?php

namespace App\Services\Connections;

use App\Enums\Connections\ActionRiskLevel;
use App\Enums\Connections\ConnectionStatus;
use App\Models\Connections\Connection;
use App\Models\Connections\ConnectionAgentAccess;
use App\Models\Connections\ConnectionAction;
use App\Models\Connections\ConnectionWorkflowAccess;
use App\Models\User;
use InvalidArgumentException;

class ConnectionActionPolicyService
{
    public function __construct(private readonly ?ConnectionSettingsService $settings = null) {}

    public function authorizeExecution(Connection $connection, ConnectionAction $action, ?User $actor = null, ?string $agentKey = null, ?string $workflowKey = null): void
    {
        $this->ensureActionBelongsToConnection($connection, $action);
        $this->ensureTenantContext($connection, $action);

        if ($connection->status !== ConnectionStatus::Active) {
            throw new InvalidArgumentException('This connection is not active.');
        }

        $this->authorizeUser($action, $actor, $agentKey || $workflowKey);

        if ($agentKey && ! $this->authorizeAgent($connection, $action, $agentKey)) {
            throw new InvalidArgumentException('This AI agent is not allowed to execute this connection action.');
        }

        if ($workflowKey && ! $this->authorizeWorkflow($connection, $action, $workflowKey)) {
            throw new InvalidArgumentException('This workflow is not allowed to execute this connection action.');
        }

        if (! $actor && ! $agentKey && ! $workflowKey) {
            throw new InvalidArgumentException('A user, AI agent, or workflow context is required to execute this action.');
        }
    }

    public function authorizeUser(ConnectionAction $action, ?User $actor, bool $contextualExecution = false): void
    {
        if ($actor && ! $actor->can('connections.actions.execute')) {
            throw new InvalidArgumentException('You are not allowed to execute this connection action.');
        }

        if (! $actor && ! $contextualExecution) {
            throw new InvalidArgumentException('You are not allowed to execute this connection action.');
        }

        if ($action->status !== 'active') {
            throw new InvalidArgumentException('This connection action is disabled.');
        }
    }

    public function authorizeAgent(Connection $connection, ConnectionAction $action, string $agentKey): bool
    {
        if (! $this->aiModeAllows($action)) {
            return false;
        }

        $grant = $connection->agentAccess()->where('agent_key', $agentKey)->first();

        if (! $grant || ! $action->enabled_for_ai) {
            return false;
        }

        $allowed = $grant->allowed_actions ?: [];

        if (! $this->allowsAction($allowed, $action->key)) {
            return false;
        }

        return ! $grant->read_only || $action->risk_level === ActionRiskLevel::Low;
    }

    public function authorizeWorkflow(Connection $connection, ConnectionAction $action, string $workflowKey): bool
    {
        $grant = $connection->workflowAccess()->where('workflow_key', $workflowKey)->first();

        if (! $grant || ! $action->enabled_for_workflows) {
            return false;
        }

        return $this->allowsAction($grant->allowed_actions ?: [], $action->key);
    }

    /**
     * Critical actions always need approval, and so does any high-risk action
     * an AI agent requests. The workspace "Require approval for dangerous
     * actions" switch only relaxes high-risk actions run by people or workflows.
     */
    public function approvalRequired(Connection $connection, ConnectionAction $action, ?string $agentKey = null, ?string $workflowKey = null): bool
    {
        $risk = $action->risk_level;

        return $action->requires_approval
            || $risk === ActionRiskLevel::Critical
            || ($risk === ActionRiskLevel::High && ($agentKey || $this->setting('dangerous_action_approval', true)))
            || $this->agentGrant($connection, $agentKey)?->approval_required
            || $this->workflowGrant($connection, $workflowKey)?->approval_required;
    }

    /**
     * The workspace "AI tool mode" ceiling: disabled exposes nothing to AI
     * agents, read_only exposes only low-risk actions, and approval_required
     * (the default) leaves actions to the normal approval rules above.
     */
    public function aiModeAllows(ConnectionAction $action): bool
    {
        return match ($this->setting('ai_tool_mode', 'approval_required')) {
            'disabled' => false,
            'read_only' => ($action->risk_level ?? ActionRiskLevel::Low) === ActionRiskLevel::Low,
            default => true,
        };
    }

    /**
     * The constructor argument is only for unit tests that build this service
     * with `new`. The container passes null for an optional nullable class
     * argument instead of resolving it, so the settings are resolved here.
     * The same applies in RetryPolicyService, WebhookSecurityService and
     * ConnectionAuditService.
     */
    private function setting(string $key, mixed $default): mixed
    {
        if (! tenancy()->initialized) {
            return $default;
        }

        return ($this->settings ?? app(ConnectionSettingsService::class))->value($key) ?? $default;
    }

    private function ensureActionBelongsToConnection(Connection $connection, ConnectionAction $action): void
    {
        if ((int) $action->connection_id !== (int) $connection->id) {
            throw new InvalidArgumentException('This action does not belong to the selected connection.');
        }
    }

    private function ensureTenantContext(Connection $connection, ConnectionAction $action): void
    {
        if (! function_exists('tenant') || ! tenancy()->initialized) {
            return;
        }

        $tenantId = (string) tenant('id');

        if ((string) $connection->tenant_id !== $tenantId || (string) $action->tenant_id !== $tenantId) {
            throw new InvalidArgumentException('This action is not available in the current tenant.');
        }
    }

    private function allowsAction(array $allowed, string $actionKey): bool
    {
        return $allowed === ['*'] || in_array($actionKey, $allowed, true);
    }

    private function agentGrant(Connection $connection, ?string $agentKey): ?ConnectionAgentAccess
    {
        return $agentKey ? $connection->agentAccess()->where('agent_key', $agentKey)->first() : null;
    }

    private function workflowGrant(Connection $connection, ?string $workflowKey): ?ConnectionWorkflowAccess
    {
        return $workflowKey ? $connection->workflowAccess()->where('workflow_key', $workflowKey)->first() : null;
    }
}
