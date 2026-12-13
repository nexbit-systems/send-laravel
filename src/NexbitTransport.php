<?php

declare(strict_types=1);

namespace Nexbit\Send\Laravel;

use Nexbit\Send\NexbitSend;
use Nexbit\Send\NexbitSendException;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Mailer\Exception\HttpTransportException;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\Header\MetadataHeader;
use Symfony\Component\Mailer\Header\TagHeader;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\MessageConverter;

/**
 * A Symfony Mailer transport (what Laravel's Mail uses) that sends through the Nexbit Send API.
 *
 * Laravel tags (->tag('welcome')) become Send tags {"welcome": "true"}; metadata (->metadata('order', 'A-20391'))
 * becomes Send metadata. Bcc recipients come from the envelope. Custom headers are passed through.
 */
final class NexbitTransport extends AbstractTransport
{
    /** Headers Send builds itself; everything else (X-..., List-..., custom) is passed through. */
    private const OWN_HEADERS = ['from', 'to', 'cc', 'bcc', 'reply-to', 'sender', 'subject', 'content-type', 'mime-version', 'date', 'message-id', 'return-path', 'content-transfer-encoding'];

    public function __construct(
        private readonly NexbitSend $client,
        private readonly array $defaults = [],
        ?EventDispatcherInterface $dispatcher = null,
        ?LoggerInterface $logger = null,
    ) {
        parent::__construct($dispatcher, $logger);
    }

    public function __toString(): string
    {
        return 'nexbit';
    }

    protected function doSend(SentMessage $message): void
    {
        $email = MessageConverter::toEmail($message->getOriginalMessage());
        $params = self::params($email, $message->getEnvelope()->getRecipients()) + $this->defaults;
        try {
            $result = $this->client->messages->send($params);
        } catch (NexbitSendException $e) {
            throw new TransportException(sprintf('Nexbit Send refused the message: %s (%s)', $e->getMessage(), $e->getErrorCode()), $e->status, $e);
        } catch (\Throwable $e) {
            throw new TransportException('Could not reach Nexbit Send: ' . $e->getMessage(), 0, $e);
        }
        if (isset($result['id']) && is_string($result['id'])) {
            $message->setMessageId($result['id']);
        }
    }

    /**
     * The Send API body for an email.
     *
     * @param list<Address> $envelopeRecipients
     * @return array<string, mixed>
     */
    public static function params(Email $email, array $envelopeRecipients = []): array
    {
        $str = static fn (array $as): array => array_map(static fn (Address $a): string => $a->toString(), $as);
        $from = $email->getFrom();
        $p = ['from' => $from !== [] ? $from[0]->toString() : '', 'to' => $str($email->getTo())];
        if ($email->getCc() !== []) {
            $p['cc'] = $str($email->getCc());
        }
        // Bcc: the envelope's recipients that are not in To or Cc (Symfony drops the Bcc header before sending).
        $visible = array_map(static fn (Address $a): string => strtolower($a->getAddress()), [...$email->getTo(), ...$email->getCc()]);
        $bcc = $email->getBcc();
        foreach ($envelopeRecipients as $r) {
            if (!in_array(strtolower($r->getAddress()), $visible, true) && !in_array(strtolower($r->getAddress()), array_map(static fn (Address $a) => strtolower($a->getAddress()), $bcc), true)) {
                $bcc[] = $r;
            }
        }
        if ($bcc !== []) {
            $p['bcc'] = array_map(static fn (Address $a): string => $a->getAddress(), $bcc);
        }
        if ($email->getReplyTo() !== []) {
            $p['reply_to'] = $str($email->getReplyTo());
        }
        $p['subject'] = (string) $email->getSubject();
        if ($email->getHtmlBody() !== null) {
            $p['html'] = (string) $email->getHtmlBody();
        }
        if ($email->getTextBody() !== null) {
            $p['text'] = (string) $email->getTextBody();
        }
        $attachments = [];
        foreach ($email->getAttachments() as $part) {
            $headers = $part->getPreparedHeaders();
            $a = [
                'filename' => (string) ($headers->getHeaderParameter('Content-Disposition', 'filename') ?? $part->getFilename() ?? 'attachment'),
                'content' => base64_encode($part->getBody()),
                'content_type' => $part->getMediaType() . '/' . $part->getMediaSubtype(),
            ];
            if ($part->getDisposition() === 'inline') {
                $a['content_id'] = $part->hasContentId() ? $part->getContentId() : $a['filename'];
            }
            $attachments[] = $a;
        }
        if ($attachments !== []) {
            $p['attachments'] = $attachments;
        }
        $headers = [];
        $tags = [];
        $metadata = [];
        foreach ($email->getHeaders()->all() as $name => $header) {
            if ($header instanceof TagHeader) {
                $tags[$header->getValue()] = 'true';
                continue;
            }
            if ($header instanceof MetadataHeader) {
                $metadata[$header->getKey()] = $header->getValue();
                continue;
            }
            if (in_array(strtolower($name), self::OWN_HEADERS, true)) {
                continue;
            }
            $headers[$header->getName()] = $header->getBodyAsString();
        }
        if ($headers !== []) {
            $p['headers'] = $headers;
        }
        if ($tags !== []) {
            $p['tags'] = $tags;
        }
        if ($metadata !== []) {
            $p['metadata'] = $metadata;
        }
        return $p;
    }
}
