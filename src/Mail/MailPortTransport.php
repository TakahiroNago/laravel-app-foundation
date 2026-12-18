<?php

namespace TakahiroNago\AppFoundation\Mail;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Response;
use InvalidArgumentException;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Message;
use Symfony\Component\Mime\MessageConverter;

/**
 * Sends mail through the MailPort HTTP API (POST {endpoint}/v1/emails).
 *
 * MailPort accepts a text body, an HTML body, or both. It has no attachments, so a message
 * with an attachment or an embedded image is refused here instead of being sent without it.
 */
class MailPortTransport extends AbstractTransport
{
    /** The message header whose value is forwarded as MailPort's Idempotency-Key. */
    public const string IDEMPOTENCY_HEADER = 'Idempotency-Key';

    /** The header added to a sent message, holding the id MailPort returned (msg_...). */
    public const string EMAIL_ID_HEADER = 'X-MailPort-Email-ID';

    private readonly string $endpoint;

    public function __construct(
        private readonly Factory $http,
        private readonly string $key,
        string $endpoint,
        private readonly int $timeout = 10,
    ) {
        if ($key === '') {
            throw new InvalidArgumentException('The MailPort API key is not set.');
        }

        if ($endpoint === '') {
            throw new InvalidArgumentException('The MailPort API endpoint is not set.');
        }

        $this->endpoint = rtrim($endpoint, '/');

        parent::__construct();
    }

    /**
     * @throws TransportException
     */
    protected function doSend(SentMessage $message): void
    {
        $original = $message->getOriginalMessage();
        $email = MessageConverter::toEmail($original);

        if ($email->getAttachments() !== []) {
            throw new TransportException('MailPort does not support attachments or embedded images.');
        }

        $from = $email->getFrom()[0] ?? $message->getEnvelope()->getSender();

        $payload = array_filter([
            'from' => $from->getName() === '' ? $from->getAddress() : $from->getName().' <'.$from->getAddress().'>',
            'to' => $this->addresses($email->getTo()),
            'cc' => $this->addresses($email->getCc()),
            'bcc' => $this->addresses($email->getBcc()),
            'reply_to' => $this->addresses($email->getReplyTo()),
            'subject' => $email->getSubject(),
            'text' => $email->getTextBody(),
            'html' => $email->getHtmlBody(),
        ], fn (mixed $value): bool => $value !== null && $value !== [] && $value !== '');

        $request = $this->http->withToken($this->key)->acceptJson()->asJson()->timeout($this->timeout);

        $idempotencyKey = $email->getHeaders()->getHeaderBody(self::IDEMPOTENCY_HEADER);

        if (is_string($idempotencyKey) && $idempotencyKey !== '') {
            $request = $request->withHeaders([self::IDEMPOTENCY_HEADER => $idempotencyKey]);
        }

        try {
            $response = $request->post($this->endpoint.'/v1/emails', $payload);
        } catch (ConnectionException $exception) {
            throw new TransportException('Request to the MailPort API failed: '.$exception->getMessage(), 0, $exception);
        }

        $id = $response->json('id');

        if (! $response->successful() || ! is_string($id) || $id === '') {
            throw new TransportException($this->failureMessage($response), $response->status());
        }

        $message->setMessageId($id);

        if ($original instanceof Message) {
            $original->getHeaders()->addTextHeader(self::EMAIL_ID_HEADER, $id);
        }
    }

    /**
     * MailPort uses only the address of a recipient, not the display name.
     *
     * @param  array<int, Address>  $addresses
     * @return list<string>
     */
    private function addresses(array $addresses): array
    {
        return array_values(array_map(fn (Address $address): string => $address->getAddress(), $addresses));
    }

    /**
     * The per-field details (`error.errors`) can name recipients, so they are left out:
     * this message ends up in the application's log.
     */
    private function failureMessage(Response $response): string
    {
        $type = $response->json('error.type');
        $detail = $response->json('error.message');

        return sprintf(
            'The MailPort API returned %d%s%s',
            $response->status(),
            is_string($type) ? ' ('.$type.')' : '',
            is_string($detail) ? ': '.$detail : '.',
        );
    }

    public function __toString(): string
    {
        return 'mailport';
    }
}
