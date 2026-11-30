<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Symfony\Component\Mime\MessageConverter;

class EmailJsTransport extends AbstractTransport
{
    public function __construct(
        private string $serviceId,
        private string $templateId,
        private string $publicKey,
        private string $privateKey = '',
    ) {
        parent::__construct();
    }

    protected function doSend(SentMessage $message): void
    {
        if (blank($this->serviceId) || blank($this->templateId) || blank($this->publicKey)) {
            throw new TransportException('EmailJS service, template, and public key must be configured.');
        }

        $email = MessageConverter::toEmail($message->getOriginalMessage());
        $recipients = $message->getEnvelope()->getRecipients();
        if (count($recipients) !== 1 || $email->getCc() !== [] || $email->getBcc() !== [] || $email->getAttachments() !== []) {
            throw new TransportException('The EmailJS template supports one recipient and no attachments.');
        }

        $payload = [
            'service_id' => $this->serviceId,
            'template_id' => $this->templateId,
            'user_id' => $this->publicKey,
            'template_params' => [
                'to_email' => $recipients[0]->getAddress(),
                'to_name' => $recipients[0]->getName(),
                'from_name' => $email->getFrom()[0]->getName(),
                'subject' => $email->getSubject(),
                'message' => $email->getTextBody() ?? strip_tags($email->getHtmlBody() ?? ''),
            ],
        ];
        if (filled($this->privateKey)) {
            $payload['accessToken'] = $this->privateKey;
        }

        try {
            $response = Http::acceptJson()
                ->connectTimeout(5)
                ->timeout(15)
                ->post('https://api.emailjs.com/api/v1.0/email/send', $payload);
        } catch (ConnectionException) {
            throw new TransportException('Could not connect to EmailJS. Check the provider status and try again.');
        }

        if ($response->status() !== 200 || trim($response->body(), " \n\r\t\"") !== 'OK') {
            $body = strtolower($response->body());
            $reason = match (true) {
                str_contains($body, 'no private key') => 'private_key_missing',
                str_contains($body, 'private key') => 'private_key_rejected',
                str_contains($body, 'non-browser') => 'non_browser_api_disabled',
                str_contains($body, 'public key'), str_contains($body, 'user id') => 'public_key_rejected',
                str_contains($body, 'origin'), str_contains($body, 'whitelist'), str_contains($body, 'allowlist') => 'origin_restricted',
                str_contains($body, 'template') => 'template_rejected',
                str_contains($body, 'service') => 'service_rejected',
                str_contains($body, 'quota'), str_contains($body, 'limit') => 'sending_limit',
                default => 'provider_rejected',
            };
            $privateKeyConfigured = filled($this->privateKey) ? 'yes' : 'no';

            throw new TransportException('EmailJS did not accept the email (HTTP '.$response->status().'; reason='.$reason.'; private_key_configured='.$privateKeyConfigured.').');
        }
    }

    public function __toString(): string
    {
        return 'emailjs';
    }
}
