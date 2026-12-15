<?php

namespace App\Mail\Transports;

use Illuminate\Support\Facades\Http;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\MessageConverter;

class BrevoTransport extends AbstractTransport
{
    public function __construct(
        protected string $apiKey,
        protected string $endpoint = 'https://api.brevo.com/v3/smtp/email',
    ) {
        parent::__construct();
    }

    protected function doSend(SentMessage $message): void
    {
        if (trim($this->apiKey) === '') {
            throw new TransportException('BREVO_API_KEY belum dikonfigurasi.');
        }

        $email = MessageConverter::toEmail($message->getOriginalMessage());
        $payload = $this->buildPayload($email);

        $response = Http::withHeaders([
            'api-key' => $this->apiKey,
            'accept' => 'application/json',
        ])
            ->timeout(15)
            ->post($this->endpoint, $payload);

        if (! $response->successful()) {
            throw new TransportException(
                sprintf('Brevo API error (HTTP %d): %s', $response->status(), $response->body())
            );
        }

        $messageId = $response->json('messageId');
        if (is_string($messageId) && $messageId !== '') {
            $message->setMessageId($messageId);
        }
    }

    /**
     * Susun payload JSON sesuai spesifikasi Brevo Transactional Email API v3.
     *
     * @return array<string, mixed>
     */
    protected function buildPayload(Email $email): array
    {
        $from = $email->getFrom();
        $senderAddress = $from[0] ?? new Address(
            (string) config('mail.from.address', 'hello@example.com'),
            (string) config('mail.from.name', config('app.name', 'Laravel'))
        );

        $payload = [
            'sender' => $this->formatAddress($senderAddress),
            'to' => $this->formatAddresses($email->getTo()),
            'subject' => (string) ($email->getSubject() ?? ''),
        ];

        if ($cc = $email->getCc()) {
            $payload['cc'] = $this->formatAddresses($cc);
        }

        if ($bcc = $email->getBcc()) {
            $payload['bcc'] = $this->formatAddresses($bcc);
        }

        if ($replyTo = $email->getReplyTo()) {
            $payload['replyTo'] = $this->formatAddress($replyTo[0]);
        }

        if (($htmlBody = $email->getHtmlBody()) !== null && $htmlBody !== '') {
            $payload['htmlContent'] = (string) $htmlBody;
        }

        if (($textBody = $email->getTextBody()) !== null && $textBody !== '') {
            $payload['textContent'] = (string) $textBody;
        }

        if ($attachments = $email->getAttachments()) {
            $payload['attachment'] = array_map(static fn ($attachment) => [
                'name' => $attachment->getFilename() ?: 'attachment',
                'content' => base64_encode($attachment->getBody()),
            ], $attachments);
        }

        return $payload;
    }

    /**
     * @param  array<int, Address>  $addresses
     * @return array<int, array<string, string>>
     */
    protected function formatAddresses(array $addresses): array
    {
        return array_values(array_map(
            fn (Address $address) => $this->formatAddress($address),
            $addresses
        ));
    }

    /**
     * @return array<string, string>
     */
    protected function formatAddress(Address $address): array
    {
        $formatted = ['email' => $address->getAddress()];

        if ($address->getName() !== '') {
            $formatted['name'] = $address->getName();
        }

        return $formatted;
    }

    public function __toString(): string
    {
        return 'brevo';
    }
}
