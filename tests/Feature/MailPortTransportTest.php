<?php

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Mail\Message;
use Illuminate\Mail\SentMessage;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Exception\TransportException;
use TakahiroNago\AppFoundation\Mail\MailPortTransport;

beforeEach(function () {
    config([
        'mail.default' => 'mailport',
        'mail.mailers.mailport' => ['transport' => 'mailport'],
        'mail.from' => ['address' => 'no-reply@example.com', 'name' => 'Shop'],
        'services.mailport' => ['key' => 'mp_test_secret', 'endpoint' => 'https://mailport.example/api/'],
    ]);
});

function fakeMailPortAccepts(string $id = 'msg_01test'): void
{
    Http::fake(['mailport.example/*' => Http::response(['id' => $id, 'status' => 'queued'], 202)]);
}

it('posts the message to the MailPort API', function () {
    fakeMailPortAccepts();

    Mail::send([], [], function (Message $message): void {
        $message->to('customer@example.net', 'Customer')
            ->cc('cc@example.net')
            ->bcc('bcc@example.net')
            ->replyTo('support@example.com')
            ->subject('ご注文ありがとうございます')
            ->text('ご注文を受け付けました。')
            ->html('<p>ご注文を受け付けました。</p>');
    });

    Http::assertSentCount(1);
    Http::assertSent(function (Request $request): bool {
        return $request->method() === 'POST'
            && $request->url() === 'https://mailport.example/api/v1/emails'
            && $request->hasHeader('Authorization', 'Bearer mp_test_secret')
            && ! $request->hasHeader('Idempotency-Key')
            && $request->data() === [
                'from' => 'Shop <no-reply@example.com>',
                'to' => ['customer@example.net'],
                'cc' => ['cc@example.net'],
                'bcc' => ['bcc@example.net'],
                'reply_to' => ['support@example.com'],
                'subject' => 'ご注文ありがとうございます',
                'text' => 'ご注文を受け付けました。',
                'html' => '<p>ご注文を受け付けました。</p>',
            ];
    });
});

it('leaves out the fields the message does not have', function () {
    fakeMailPortAccepts();
    config(['mail.from' => ['address' => 'no-reply@example.com', 'name' => null]]);

    Mail::raw('本文', fn (Message $message) => $message->to('customer@example.net')->subject('件名'));

    Http::assertSent(fn (Request $request): bool => $request->data() === [
        'from' => 'no-reply@example.com',
        'to' => ['customer@example.net'],
        'subject' => '件名',
        'text' => '本文',
    ]);
});

it('records the id MailPort returned on the sent message', function () {
    fakeMailPortAccepts('msg_01abc');

    $sent = Mail::raw('本文', fn (Message $message) => $message->to('customer@example.net')->subject('件名'));

    expect($sent->getMessageId())->toBe('msg_01abc')
        ->and($sent->getOriginalMessage()->getHeaders()->getHeaderBody(MailPortTransport::EMAIL_ID_HEADER))->toBe('msg_01abc');
});

it('forwards an Idempotency-Key header set on the message', function () {
    fakeMailPortAccepts();

    Mail::raw('本文', function (Message $message): void {
        $message->to('customer@example.net')->subject('件名');
        $message->getHeaders()->addTextHeader(MailPortTransport::IDEMPOTENCY_HEADER, 'order-1234-confirmation');
    });

    Http::assertSent(fn (Request $request): bool => $request->hasHeader('Idempotency-Key', 'order-1234-confirmation'));
});

it('prefers the key and the endpoint set on the mailer', function () {
    Http::fake(['other.example/*' => Http::response(['id' => 'msg_01test'], 202)]);
    config(['mail.mailers.mailport' => [
        'transport' => 'mailport',
        'key' => 'mp_live_mailer',
        'endpoint' => 'https://other.example/api',
    ]]);

    Mail::raw('本文', fn (Message $message) => $message->to('customer@example.net')->subject('件名'));

    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://other.example/api/v1/emails'
        && $request->hasHeader('Authorization', 'Bearer mp_live_mailer'));
});

it('refuses a message with an attachment without calling the API', function () {
    fakeMailPortAccepts();

    expect(fn () => Mail::raw('本文', function (Message $message): void {
        $message->to('customer@example.net')->subject('件名')->attachData('data', 'invoice.txt');
    }))->toThrow(TransportException::class, 'attachments');

    Http::assertNothingSent();
});

it('reports the error type and message of a rejected request, but not the recipients', function () {
    Http::fake(['mailport.example/*' => Http::response(['error' => [
        'type' => 'recipient_suppressed',
        'message' => 'One or more recipients are on your suppression list.',
        'errors' => ['to' => ['gone@example.net is on your suppression list (bounce).']],
    ]], 422)]);

    try {
        Mail::raw('本文', fn (Message $message) => $message->to('gone@example.net')->subject('件名'));
        $this->fail('The transport did not throw.');
    } catch (TransportException $exception) {
        expect($exception->getCode())->toBe(422)
            ->and($exception->getMessage())->toContain('422', 'recipient_suppressed', 'suppression list')
            ->and($exception->getMessage())->not->toContain('gone@example.net');
    }
});

it('fails when the response is not JSON', function () {
    Http::fake(['mailport.example/*' => Http::response('<html>Bad Gateway</html>', 502)]);

    expect(fn () => Mail::raw('本文', fn (Message $message) => $message->to('customer@example.net')->subject('件名')))
        ->toThrow(TransportException::class, 'The MailPort API returned 502.');
});

it('fails when a successful response has no id', function () {
    Http::fake(['mailport.example/*' => Http::response(['status' => 'queued'], 200)]);

    expect(fn () => Mail::raw('本文', fn (Message $message) => $message->to('customer@example.net')->subject('件名')))
        ->toThrow(TransportException::class);
});

it('turns a connection failure into a transport exception', function () {
    Http::fake(fn () => throw new ConnectionException('Connection timed out'));

    expect(fn () => Mail::raw('本文', fn (Message $message) => $message->to('customer@example.net')->subject('件名')))
        ->toThrow(TransportException::class, 'Connection timed out');
});

it('lets the failover mailer use the next mailer when MailPort is down', function () {
    Http::fake(['mailport.example/*' => Http::response(['error' => ['type' => 'internal_error']], 500)]);
    config([
        'mail.default' => 'failover',
        'mail.mailers.failover' => ['transport' => 'failover', 'mailers' => ['mailport', 'array']],
        'mail.mailers.array' => ['transport' => 'array'],
    ]);

    $sent = Mail::raw('本文', fn (Message $message) => $message->to('customer@example.net')->subject('件名'));

    // MailPort was tried once and refused; the message was then sent by the array mailer.
    Http::assertSentCount(1);
    expect($sent)->toBeInstanceOf(SentMessage::class)
        ->and($sent->getOriginalMessage()->getHeaders()->has(MailPortTransport::EMAIL_ID_HEADER))->toBeFalse();
});

it('does not create the transport without a key', function () {
    config(['services.mailport.key' => null]);

    expect(fn () => Mail::raw('本文', fn (Message $message) => $message->to('customer@example.net')->subject('件名')))
        ->toThrow(InvalidArgumentException::class, 'API key');
});

it('does not create the transport without an endpoint', function () {
    config(['services.mailport.endpoint' => null]);

    expect(fn () => Mail::raw('本文', fn (Message $message) => $message->to('customer@example.net')->subject('件名')))
        ->toThrow(InvalidArgumentException::class, 'API endpoint');
});
