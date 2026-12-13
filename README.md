# nexbit/send-laravel

Send Laravel mail through the [Nexbit Send](https://send.getnexbit.com) API: queues, Mailables, notifications,
attachments, inline images, tags and metadata all work. Laravel 10, 11 and 12. MIT.

## Quick start

```sh
composer require nexbit/send-laravel guzzlehttp/guzzle
```

`config/mail.php`, under `mailers`:

```php
'nexbit' => ['transport' => 'nexbit'],
```

`.env`:

```sh
MAIL_MAILER=nexbit
NEXBIT_SEND_API_KEY=nbk_live_...
MAIL_FROM_ADDRESS=orders@kolade.example
```

That's it: `Mail::to($user)->send(new OrderShipped($order));` now goes through Nexbit Send. The package registers
itself (package discovery).

## Details

- `->tag('receipt')` becomes the Send tag `receipt: true`; `->metadata('order_id', 'A-20391')` becomes Send metadata
  (it comes back in webhooks).
- Custom headers (`X-...`, `List-...`) are passed through; Send builds From, To, Subject, Message-ID and the MIME
  structure itself.
- The Send message id (`msg_...`) is set as the sent message's id, so `MessageSent` listeners can store it.
- Per-mailer options in `config/mail.php`: `'nexbit' => ['transport' => 'nexbit', 'stream' => 'broadcast', 'ip_pool' => 'marketing']`.
- Other settings in `.env`: `NEXBIT_SEND_API_URL`, `NEXBIT_SEND_TIMEOUT`, `NEXBIT_SEND_MAX_RETRIES`,
  `NEXBIT_SEND_ACCOUNT` (a sub-account).
- The API client is in the container too: `app(\Nexbit\Send\NexbitSend::class)->templates->list()`.

Prefer SMTP? Laravel's `smtp` mailer works with Send's SMTP relay as well; see the Laravel guide in the Send docs.
