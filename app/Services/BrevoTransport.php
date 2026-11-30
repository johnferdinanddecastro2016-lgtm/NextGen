<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\MessageConverter;

class BrevoTransport extends AbstractTransport
{
    public function __construct(private string $apiKey)
    {
        parent::__construct();
    }

    protected function doSend(SentMessage $message): void
    {
        if (blank($this->apiKey)) {
            throw new TransportException('Brevo API key is not configured.');
        }

        $email = MessageConverter::toEmail($message->getOriginalMessage());
        $payload = [
            'sender' => $this->address($email->getFrom()[0]),
            'subject' => $email->getSubject(),
        ];

        foreach (['to' => $email->getTo(), 'cc' => $email->getCc(), 'bcc' => $email->getBcc()] as $field => $addresses) {
            if ($addresses !== []) {
                $payload[$field] = array_map($this->address(...), $addresses);
            }
        }

        if ($email->getReplyTo() !== []) {
            $payload['replyTo'] = $this->address($email->getReplyTo()[0]);
        }
        if ($email->getHtmlBody() !== null) {
            $payload['htmlContent'] = $email->getHtmlBody();
        } elseif ($email->getTextBody() !== null) {
            $payload['textContent'] = $email->getTextBody();
        }
        foreach ($email->getAttachments() as $attachment) {
            $payload['attachment'][] = [
                'name' => $attachment->getFilename() ?? 'attachment',
                'content' => base64_encode($attachment->getBody()),
            ];
        }

        try {
            $response = Http::withHeaders(['api-key' => $this->apiKey])
                ->acceptJson()
                ->connectTimeout(5)
                ->timeout(15)
                ->post('https://api.brevo.com/v3/smtp/email', $payload);
        } catch (ConnectionException) {
            throw new TransportException('Could not connect to Brevo. Check the provider status and try again.');
        }

        if (! $response->successful()) {
            throw new TransportException('Brevo rejected the email (HTTP '.$response->status().'). Check the API key, verified sender, account activation, and sending quota.');
        }
        $messageId = $response->json('messageId');
        if (! is_string($messageId) || blank($messageId)) {
            throw new TransportException('Brevo did not return an email acceptance ID.');
        }

        $message->setMessageId($messageId);
    }

    /** @return array{email: string, name?: string} */
    private function address(Address $address): array
    {
        return array_filter(['email' => $address->getAddress(), 'name' => $address->getName()], fn (string $value): bool => $value !== '');
    }

    public function __toString(): string
    {
        return 'brevo';
    }
}
