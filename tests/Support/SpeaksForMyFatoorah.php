<?php

namespace Tests\Support;

use App\Services\MyFatoorah\GatewayConfigRepository;
use App\Services\MyFatoorah\WebhookSignatureVerifier;

/**
 * MyFatoorah's half of a conversation: the account the platform holds with it, what it answers when it is asked about a payment, and the webhook it
 * sends, signed the way it signs one. For a test whose world has the tables of {@see BuildsMyFatoorahSchema}, whatever else it is built of.
 */
trait SpeaksForMyFatoorah
{
    /** Save credentials for one or both modes, and switch the gateway on. */
    protected function configureGateway(
        string $mode = 'test',
        ?string $apiKey = 'test-api-key',
        ?string $webhookSecret = 'test-webhook-secret',
        bool $active = true,
    ): void {
        $repo = app(GatewayConfigRepository::class);

        $repo->save(
            active: $active,
            mode: $mode,
            secrets: ['api_key' => $apiKey, 'webhook_secret' => $webhookSecret],
            secretsMode: $mode,
        );

        $repo->forget();
    }

    /** A payment-details body for `GET /v3/payments/{id}`, in MyFatoorah's v3 shape. */
    protected function paymentDetails(
        string $externalIdentifier,
        string $invoiceStatus = 'PAID',
        string $transactionStatus = 'SUCCESS',
        string $amount = '150.00',
        string $currency = 'SAR',
        string $paymentId = 'PAY-1',
        string $invoiceId = 'INV-1',
        array $overrides = [],
    ): array {
        return array_replace_recursive([
            'IsSuccess' => true,
            'Message' => '',
            'ValidationErrors' => null,
            'Data' => [
                'Invoice' => [
                    'Id' => $invoiceId,
                    'Status' => $invoiceStatus,
                    'Reference' => '2026000001',
                    'ExternalIdentifier' => $externalIdentifier,
                    'UserDefinedField' => null,
                ],
                'Transaction' => [
                    'Id' => 'TXN-1',
                    'Status' => $transactionStatus,
                    'PaymentMethod' => 'MADA',
                    'PaymentId' => $paymentId,
                    'ReferenceId' => 'REF-1',
                    'TrackId' => 'TRK-1',
                    'AuthorizationId' => 'AUTH-1',
                    'Error' => ['Code' => '', 'Message' => '', 'ResponseCode' => '00'],
                    'Card' => ['Brand' => 'MADA', 'Number' => '440647xxxxxx1234', 'NameOnCard' => 'TEST CARD'],
                ],
                'Customer' => ['Name' => 'Test Customer', 'Mobile' => '0551234567', 'Email' => 'c@example.com'],
                'Amount' => [
                    'BaseCurrency' => $currency,
                    'ValueInBaseCurrency' => $amount,
                    'DisplayCurrency' => $currency,
                    'ValueInDisplayCurrency' => $amount,
                    'PayCurrency' => $currency,
                    'ValueInPayCurrency' => $amount,
                    'ServiceCharge' => '0.00',
                    'ReceivableAmount' => $amount,
                ],
                'Suppliers' => [],
            ],
        ], $overrides);
    }

    /** A PAYMENT_STATUS_CHANGED webhook envelope. */
    protected function webhookPayload(
        string $externalIdentifier,
        string $invoiceStatus = 'PAID',
        string $transactionStatus = 'SUCCESS',
        string $paymentId = 'PAY-1',
        string $invoiceId = 'INV-1',
        string $eventReference = 'EV-1',
    ): array {
        return [
            'Event' => [
                'Code' => 1,
                'Name' => 'PAYMENT_STATUS_CHANGED',
                'CountryIsoCode' => 'SAU',
                'CreationDate' => now()->utc()->format('Y-m-d\TH:i:s\Z'),
                'Reference' => $eventReference,
            ],
            'Data' => [
                'Invoice' => [
                    'Id' => $invoiceId,
                    'Status' => $invoiceStatus,
                    'ExternalIdentifier' => $externalIdentifier,
                ],
                'Transaction' => [
                    'Status' => $transactionStatus,
                    'PaymentId' => $paymentId,
                ],
            ],
        ];
    }

    /**
     * The signature MyFatoorah would send for a payload: HMAC-SHA256 of the documented five-field
     * string, keyed with the secret as raw binary, base64-encoded.
     */
    protected function signatureFor(array $payload, string $secret = 'test-webhook-secret'): string
    {
        return app(WebhookSignatureVerifier::class)
            ->expectedSignature($payload, 1, $secret);
    }
}
