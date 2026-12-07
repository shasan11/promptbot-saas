<?php

namespace App\Services\Reporting;

use App\Models\Inbox\Conversation;
use App\Services\Tenant\TenantSettingsService;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ConversationReportCsv
{
    public const COLUMNS = [
        'public_uuid' => 'Conversation UUID', 'status' => 'Status', 'priority' => 'Priority',
        'channel' => 'Channel', 'created_at' => 'Created', 'first_response_at' => 'First response',
    ];

    public function timezone(): string
    {
        return app(TenantSettingsService::class)->get('localization.default_timezone') ?: config('app.timezone', 'UTC');
    }

    public function filters(array $input, ?CarbonImmutable $now = null): array
    {
        $now = ($now ?? CarbonImmutable::now())->setTimezone($this->timezone());

        return [
            'from' => CarbonImmutable::parse($input['from'] ?? $now->subDays(30), $now->timezone)->toDateString(),
            'to' => CarbonImmutable::parse($input['to'] ?? $now, $now->timezone)->toDateString(),
        ];
    }

    /** @return array{CarbonImmutable, CarbonImmutable} */
    public function range(array $input, ?CarbonImmutable $now = null): array
    {
        $timezone = $this->timezone();
        $filters = $this->filters($input, $now);
        $first = CarbonImmutable::parse($filters['from'], $timezone);
        $last = CarbonImmutable::parse($filters['to'], $timezone);
        if ($input['rolling'] ?? false) {
            $length = $first->diffInDays($last);
            $last = ($now ?? CarbonImmutable::now())->setTimezone($timezone)->startOfDay();
            $first = $last->subDays((int) $length);
        }

        return [$first->startOfDay()->utc(), $last->endOfDay()->utc()];
    }

    public function download(array $filters): StreamedResponse
    {
        return response()->streamDownload(function () use ($filters): void {
            $stream = fopen('php://output', 'w');
            try {
                $this->write($stream, $filters, array_keys(self::COLUMNS));
            } finally {
                fclose($stream);
            }
        }, 'conversation-report.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function generate(array $filters, array $columns, CarbonImmutable $now): string
    {
        $stream = fopen('php://temp', 'w+');
        try {
            $this->write($stream, $filters, $columns, $now);
            rewind($stream);

            return stream_get_contents($stream);
        } finally {
            fclose($stream);
        }
    }

    /** @param resource $stream */
    private function write($stream, array $filters, array $columns, ?CarbonImmutable $now = null): void
    {
        $columns = array_values(array_intersect($columns, array_keys(self::COLUMNS)));
        fputcsv($stream, array_map(fn ($column) => self::COLUMNS[$column], $columns), escape: '');
        $range = $this->range($filters, $now);
        Conversation::with('channel:id,name')->whereBetween('created_at', $range)->chunkById(500, function ($conversations) use ($stream, $columns): void {
            foreach ($conversations as $conversation) {
                $values = array_map(function (string $column) use ($conversation) {
                    $value = $column === 'channel' ? $conversation->channel?->name : $conversation->{$column};
                    if ($value instanceof DateTimeInterface) {
                        return $value->format('Y-m-d H:i:s');
                    }

                    return is_string($value) && preg_match('/^(?:\s*[=+@-]|[\t\r\n])/', $value) ? "'".$value : $value;
                }, $columns);
                fputcsv($stream, $values, escape: '');
            }
        });
    }
}
