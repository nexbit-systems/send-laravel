<?php

declare(strict_types=1);

namespace Nexbit\Send\Laravel;

use Illuminate\Mail\MailManager;
use Illuminate\Support\ServiceProvider;
use Nexbit\Send\NexbitSend;

/**
 * Registers the Nexbit Send client (resolve NexbitSend::class anywhere) and the "nexbit" mail transport.
 *
 * config/services.php:  'nexbit' => ['key' => env('NEXBIT_SEND_API_KEY')],
 * config/mail.php:      'mailers' => ['nexbit' => ['transport' => 'nexbit'], ...],
 * .env:                 MAIL_MAILER=nexbit
 */
final class NexbitSendServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/nexbit-send.php', 'services.nexbit');
        $this->app->singleton(NexbitSend::class, static function ($app): NexbitSend {
            $c = $app['config']->get('services.nexbit', []);
            $options = array_filter([
                'base_url' => $c['base_url'] ?? null,
                'timeout' => isset($c['timeout']) ? (float) $c['timeout'] : null,
                'max_retries' => isset($c['max_retries']) ? (int) $c['max_retries'] : null,
                'account' => $c['account'] ?? null,
            ], static fn ($v) => $v !== null && $v !== '');
            return new NexbitSend($c['key'] ?? null, $options);
        });
    }

    public function boot(): void
    {
        $this->callAfterResolving(MailManager::class, function (MailManager $manager): void {
            $manager->extend('nexbit', function (array $config = []) {
                $defaults = array_filter([
                    'stream' => $config['stream'] ?? null,
                    'ip_pool' => $config['ip_pool'] ?? null,
                ], static fn ($v) => $v !== null && $v !== '');
                return new NexbitTransport($this->app->make(NexbitSend::class), $defaults);
            });
        });
    }
}
