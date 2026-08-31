<?php

namespace Tests\Feature\Tenant\Admin\Channel;

use App\Models\Channel\Channel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithTenancy;
use Tests\TestCase;

/**
 * IMAP was a selectable "incoming provider" with no credential fields behind
 * it anywhere in the stack — selecting it persisted nothing, so the channel
 * silently could never receive mail. These pin the fix: IMAP credentials
 * save and are retrievable by the fetch job, and — since incoming (IMAP) and
 * outgoing (SMTP) are independent settings a channel can use simultaneously —
 * configuring one must never wipe the other.
 */
class EmailChannelImapTest extends TestCase
{
    use InteractsWithTenancy, RefreshDatabase;

    protected function tearDown(): void
    {
        $this->cleanUpTenants();
        parent::tearDown();
    }

    public function test_imap_credentials_save_and_are_readable_by_the_fetch_job(): void
    {
        [$tenant, $domain] = $this->createTenantWithDomain();
        $user = $this->createTenantUser($tenant);

        $response = $this->actingAs($user, 'tenant')->post("http://{$domain}/channels", [
            'type' => 'email', 'name' => 'Support Inbox', 'status' => 'draft',
            'email' => ['inbox_address' => 'support@example.test', 'incoming_provider' => 'imap', 'outgoing_provider' => 'laravel_mail', 'imap_mailbox' => 'INBOX'],
            'credentials' => ['imap_host' => 'mail.example.test', 'imap_port' => 993, 'imap_username' => 'support@example.test', 'imap_password' => 'secret-pass', 'imap_encryption' => 'ssl'],
        ]);

        $response->assertRedirect();
        tenancy()->initialize($tenant);
        $channel = Channel::query()->where('type', 'email')->sole();
        $this->assertSame('imap', $channel->emailSettings->incoming_provider);
        $this->assertSame('INBOX', $channel->emailSettings->imap_mailbox);

        $payload = $channel->credential->encrypted_payload;
        $this->assertSame('mail.example.test', $payload['imap_host']);
        $this->assertSame('support@example.test', $payload['imap_username']);
        $this->assertSame('secret-pass', $payload['imap_password']);

        // Never serialised, even though it is readable server-side.
        $this->assertArrayNotHasKey('encrypted_payload', $channel->credential->toArray());

        tenancy()->end();
    }

    public function test_configuring_imap_does_not_wipe_previously_saved_smtp_credentials(): void
    {
        [$tenant, $domain] = $this->createTenantWithDomain();
        $user = $this->createTenantUser($tenant);

        tenancy()->initialize($tenant);
        $channel = Channel::create(['type' => 'email', 'name' => 'Support', 'status' => 'draft']);
        $channel->emailSettings()->create(['inbox_address' => 'support@example.test', 'incoming_provider' => 'webhook', 'outgoing_provider' => 'smtp']);
        $channel->credential()->create(['provider' => 'smtp', 'encrypted_payload' => ['host' => 'smtp.example.test', 'port' => 587, 'username' => 'smtpuser', 'password' => 'smtp-secret', 'encryption' => 'tls'], 'status' => 'active', 'last_rotated_at' => now(), 'rotated_by' => $user->id]);
        tenancy()->end();

        $response = $this->actingAs($user, 'tenant')->put("http://{$domain}/channels/{$channel->public_uuid}", [
            'type' => 'email', 'name' => 'Support', 'status' => 'draft',
            'email' => ['inbox_address' => 'support@example.test', 'incoming_provider' => 'imap', 'outgoing_provider' => 'smtp', 'imap_mailbox' => 'INBOX'],
            // SMTP fields left blank on purpose — editing to add IMAP must not require re-typing the already-saved SMTP secrets.
            'credentials' => ['imap_host' => 'mail.example.test', 'imap_port' => 993, 'imap_username' => 'support@example.test', 'imap_password' => 'imap-secret', 'imap_encryption' => 'ssl'],
        ]);

        $response->assertRedirect();
        tenancy()->initialize($tenant);
        $payload = $channel->credential->fresh()->encrypted_payload;
        $this->assertSame('smtp.example.test', $payload['host'], 'SMTP host must survive an edit that only touched IMAP fields.');
        $this->assertSame('smtp-secret', $payload['password']);
        $this->assertSame('mail.example.test', $payload['imap_host']);
        $this->assertSame('imap-secret', $payload['imap_password']);
        tenancy()->end();
    }
}
