<?php

namespace App\Logging;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Monolog\Handler\AbstractProcessingHandler;
use Monolog\Logger;

/**
 * Pushes error/critical log records (unhandled 500s, failed queue jobs) to Slack and/or Telegram.
 * Identical alerts are de-duplicated for ALERT_DEDUPE_SECONDS; delivery never throws or blocks > 2s.
 */
class AlertWebhookHandler extends AbstractProcessingHandler
{
    public function __construct($level = Logger::ERROR, bool $bubble = true)
    {
        parent::__construct($level, $bubble);
    }

    protected function write(array $record): void
    {
        $slack = (string) config('security.alerts.slack_webhook_url');
        $botToken = (string) config('security.alerts.telegram_bot_token');
        $chatId = (string) config('security.alerts.telegram_chat_id');
        $emailTo = (string) config('security.alerts.email_to');

        if ($slack === '' && $emailTo === '' && ($botToken === '' || $chatId === '')) {
            return;
        }

        try {
            $fingerprint = 'alert:dedupe:' . sha1($record['level_name'] . '|' . $record['message']);
            if (!Cache::add($fingerprint, true, (int) config('security.alerts.dedupe_seconds', 300))) {
                return;
            }

            $context = $record['context'] ?? [];
            $exception = $context['exception'] ?? null;
            $text = sprintf(
                "[%s] %s %s\n%s%s",
                config('app.env'),
                $record['level_name'],
                config('app.name'),
                $record['message'],
                $exception instanceof \Throwable
                    ? "\n" . get_class($exception) . ' @ ' . $exception->getFile() . ':' . $exception->getLine()
                    : ''
            );
            if (!empty($record['extra']['request_id']) || !empty($context['request_id'])) {
                $text .= "\nrequest_id: " . ($context['request_id'] ?? $record['extra']['request_id']);
            }
            $text = mb_substr($text, 0, 3500);

            if ($slack !== '') {
                Http::timeout(2)->connectTimeout(1)->post($slack, ['text' => $text]);
            }
            if ($botToken !== '' && $chatId !== '') {
                Http::timeout(2)->connectTimeout(1)->post("https://api.telegram.org/bot{$botToken}/sendMessage", [
                    'chat_id' => $chatId,
                    'text' => $text,
                    'disable_web_page_preview' => true,
                ]);
            }
            if ($emailTo !== '' && filter_var($emailTo, FILTER_VALIDATE_EMAIL)) {
                Mail::raw($text, function ($message) use ($emailTo, $record) {
                    $message->to($emailTo)->subject(sprintf('[%s] %s: %s', config('app.env'), $record['level_name'], config('app.name')));
                });
            }
        } catch (\Throwable) {
            // Alerting must never break the request or the worker
        }
    }
}
