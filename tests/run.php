<?php

declare(strict_types=1);

// php tests/run.php: checks the transport against Symfony Mailer with an in-process Send API.
// Uses Composer's autoloader when present, otherwise NEXBIT_PHP_DEPS (a system PHP library folder).
$vendor = __DIR__ . '/../vendor/autoload.php';
if (is_file($vendor)) {
    require $vendor;
}
spl_autoload_register(static function (string $class): void {
    $map = [
        'Nexbit\\Send\\Laravel\\' => __DIR__ . '/../src/',
        'Nexbit\\Send\\Tests\\' => __DIR__ . '/../../nexbit-send/tests/',
        'Nexbit\\Send\\' => __DIR__ . '/../../nexbit-send/src/',
    ];
    foreach ($map as $prefix => $dir) {
        if (str_starts_with($class, $prefix)) {
            $f = $dir . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
            if (is_file($f)) {
                require $f;
            }
            return;
        }
    }
    $deps = getenv('NEXBIT_PHP_DEPS');
    if ($deps) {
        foreach ([$class, str_replace('Egulias\\EmailValidator\\', 'Egulias/EmailValidator/', $class)] as $c) {
            $f = rtrim($deps, '/') . '/' . str_replace('\\', '/', $c) . '.php';
            if (is_file($f)) {
                require $f;
                return;
            }
        }
    }
});

use GuzzleHttp\Psr7\HttpFactory;
use Nexbit\Send\Laravel\NexbitTransport;
use Nexbit\Send\NexbitSend;
use Nexbit\Send\Tests\Fake;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\Header\MetadataHeader;
use Symfony\Component\Mailer\Header\TagHeader;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

$failures = 0;
$count = 0;
function check(bool $ok, string $what): void
{
    global $failures, $count;
    $count++;
    if (!$ok) {
        $failures++;
        fwrite(STDERR, "FAIL: {$what}\n");
    }
}

$fake = new Fake();
$f = new HttpFactory();
$client = new NexbitSend('nbk_test_abc', ['base_url' => 'https://send.test', 'http_client' => $fake, 'request_factory' => $f, 'stream_factory' => $f, 'max_retries' => 0]);
$transport = new NexbitTransport($client, ['stream' => 'transactional']);

$email = (new Email())
    ->from(new Address('orders@kolade.example', 'Kolade Market'))
    ->to('ada@example.test')
    ->cc('ops@kolade.example')
    ->bcc('audit@kolade.example')
    ->replyTo('help@kolade.example')
    ->subject('Your receipt for order A-20391')
    ->text('Thank you, Ada.')
    ->html('<p>Thank you, <strong>Ada</strong>.</p><img src="cid:logo">')
    ->attach('PDF-BYTES', 'receipt.pdf', 'application/pdf')
    ->embed('PNG-BYTES', 'logo', 'image/png');
$email->getHeaders()->addTextHeader('X-Order', 'A-20391');
$email->getHeaders()->add(new TagHeader('receipt'));
$email->getHeaders()->add(new MetadataHeader('order_id', 'A-20391'));

$fake->answer(Fake::json(202, ['id' => 'msg_01', 'object' => 'message', 'status' => 'queued', 'recipients' => []]));
$sent = $transport->send($email);
$body = json_decode((string) $fake->seen[0]->getBody(), true);

check((string) $fake->seen[0]->getUri() === 'https://send.test/v1/messages', 'posts to /v1/messages');
check($body['from'] === '"Kolade Market" <orders@kolade.example>', 'from with name: ' . $body['from']);
check($body['to'] === ['ada@example.test'] && $body['cc'] === ['ops@kolade.example'] && $body['bcc'] === ['audit@kolade.example'], 'to, cc, bcc');
check($body['reply_to'] === ['help@kolade.example'], 'reply-to');
check($body['subject'] === 'Your receipt for order A-20391' && $body['text'] === 'Thank you, Ada.' && str_contains($body['html'], '<strong>Ada</strong>'), 'subject and bodies');
check(count($body['attachments']) === 2, 'two attachments');
check($body['attachments'][0] === ['filename' => 'receipt.pdf', 'content' => base64_encode('PDF-BYTES'), 'content_type' => 'application/pdf'], 'file attachment');
check($body['attachments'][1]['content_id'] === 'logo' && $body['attachments'][1]['content_type'] === 'image/png', 'inline image keeps its content id');
check(($body['headers'] ?? []) === ['X-Order' => 'A-20391'], 'custom header passed, own headers not: ' . json_encode($body['headers'] ?? null));
check($body['tags'] === ['receipt' => 'true'] && $body['metadata'] === ['order_id' => 'A-20391'], 'tags and metadata');
check($body['stream'] === 'transactional', 'mailer defaults');
check($sent !== null && $sent->getMessageId() === 'msg_01', 'message id from Send');
check((string) $transport === 'nexbit', 'transport name');

// Envelope-only recipients become bcc.
$e2 = (new Email())->from('a@kolade.example')->to('ada@example.test')->subject('s')->text('t');
$p = NexbitTransport::params($e2, [new Address('ada@example.test'), new Address('hidden@example.test')]);
check($p['bcc'] === ['hidden@example.test'], 'envelope-only recipient is bcc');
check(!isset($p['html']) && !isset($p['attachments']) && !isset($p['headers']), 'no empty fields');

// A refusal is a TransportException with the Send code.
$fake->answer(Fake::json(403, ['error' => ['type' => 'permission', 'code' => 'sending_limit_reached', 'message' => 'Your plan limit is reached.']]));
try {
    $transport->send($e2);
    check(false, 'refusal should throw');
} catch (TransportException $e) {
    check(str_contains($e->getMessage(), 'sending_limit_reached'), 'refusal carries the code');
}

echo "{$count} checks, {$failures} failed\n";
exit($failures === 0 ? 0 : 1);
