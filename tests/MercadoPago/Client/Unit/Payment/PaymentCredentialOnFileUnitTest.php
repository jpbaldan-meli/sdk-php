<?php

namespace MercadoPago\Tests\Client\Unit\Payment;

use MercadoPago\Client\Common\RequestOptions;
use MercadoPago\Client\Payment\PaymentClient;
use MercadoPago\MercadoPagoConfig;
use MercadoPago\Net\MPHttpClient;
use MercadoPago\Net\MPRequest;
use MercadoPago\Net\MPResponse;
use MercadoPago\Resources\Payment\ExpandedGatewayReference;
use MercadoPago\Resources\Payment\InvoicePeriod;
use MercadoPago\Resources\Payment\Location;
use MercadoPago\Resources\Payment\NetworkData;
use MercadoPago\Resources\Payment\SubscriptionSequence;
use MercadoPago\Resources\Payment\TransactionData;
use MercadoPago\Resources\Payment\TransactionDataReference;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Credential-on-file (Automatic Payments) coverage for the Payments API:
 * response mapping of card-network identifiers and custom header formats.
 */
final class PaymentCredentialOnFileUnitTest extends TestCase
{
    private FakeCapturingHttpClient $http_client;

    protected function setUp(): void
    {
        MercadoPagoConfig::setAccessToken('TEST-ACCESS-TOKEN');
        $this->http_client = new FakeCapturingHttpClient();
        MercadoPagoConfig::setHttpClient($this->http_client);
    }

    public function testRealPayloadKeepsMastercardNetworkTransactionLinkId(): void
    {
        $this->http_client->respondWith(json_decode(
            '{"id":1,"point_of_interaction":null,"expanded":{"gateway":{"reference":{"network_transaction_id":"MDSNGCVWM0917","network_transaction_link_id":"Io20sTh_QtWjHMkJ047gmw"}}}}',
            true
        ));

        $payment = (new PaymentClient())->get(1);

        $this->assertSame(1, $payment->id);
        $this->assertNull($payment->point_of_interaction);
        $reference = $payment->expanded->gateway->reference;
        $this->assertInstanceOf(ExpandedGatewayReference::class, $reference);
        $this->assertSame('MDSNGCVWM0917', $reference->network_transaction_id);
        $this->assertSame('Io20sTh_QtWjHMkJ047gmw', $reference->network_transaction_link_id);
    }

    public function testExpandedGatewayReferenceKeepsDeprecatedNetworkData(): void
    {
        $property = new \ReflectionProperty(ExpandedGatewayReference::class, 'network_data');
        $this->assertStringContainsString('@deprecated', (string) $property->getDocComment());
        $this->assertSame(NetworkData::class, (new ExpandedGatewayReference())->getMap()['network_data']);
    }

    public function testVisaPayloadWithoutLinkIdLeavesItNull(): void
    {
        $this->http_client->respondWith([
            'id' => 2,
            'point_of_interaction' => null,
            'expanded' => ['gateway' => ['reference' => ['network_transaction_id' => '584123456789012']]],
        ]);

        $payment = (new PaymentClient())->get(2);

        $reference = $payment->expanded->gateway->reference;
        $this->assertSame('584123456789012', $reference->network_transaction_id);
        $this->assertTrue(property_exists($reference, 'network_transaction_link_id'));
        $this->assertNull($reference->network_transaction_link_id);
    }

    public function testPopulatedPointOfInteractionKeepsSubscriptionFields(): void
    {
        $this->http_client->respondWith([
            'id' => 3,
            'point_of_interaction' => [
                'type' => 'CREDENTIAL_ON_FILE',
                'sub_type' => 'recurring',
                'transaction_data' => [
                    'first_transaction' => false,
                    'storage' => 'stored',
                    'transaction_initiator' => 'merchant',
                    'network_data' => [
                        'transaction_id' => 'MDSNGCVWM0917',
                        'transaction_link_id' => 'Io20sTh_QtWjHMkJ047gmw',
                    ],
                    'reference' => ['id' => '1234567890'],
                    'subscription_id' => 'SUB-001',
                    'subscription_sequence' => ['number' => 2, 'total' => 12],
                    'invoice_period' => ['period' => 1, 'type' => 'monthly'],
                    'billing_date' => '2026-02-25',
                ],
            ],
        ]);

        $payment = (new PaymentClient())->get(3);

        $this->assertSame('CREDENTIAL_ON_FILE', $payment->point_of_interaction->type);
        $data = $payment->point_of_interaction->transaction_data;
        $this->assertInstanceOf(TransactionData::class, $data);
        $this->assertFalse($data->first_transaction);
        $this->assertSame('stored', $data->storage);
        $this->assertSame('merchant', $data->transaction_initiator);
        $this->assertInstanceOf(NetworkData::class, $data->network_data);
        $this->assertSame('MDSNGCVWM0917', $data->network_data->transaction_id);
        $this->assertSame('Io20sTh_QtWjHMkJ047gmw', $data->network_data->transaction_link_id);
        $this->assertInstanceOf(TransactionDataReference::class, $data->reference);
        $this->assertSame('1234567890', $data->reference->id);
        $this->assertSame('SUB-001', $data->subscription_id);
        $this->assertInstanceOf(SubscriptionSequence::class, $data->subscription_sequence);
        $this->assertSame(2, $data->subscription_sequence->number);
        $this->assertSame(12, $data->subscription_sequence->total);
        $this->assertInstanceOf(InvoicePeriod::class, $data->invoice_period);
        $this->assertSame(1, $data->invoice_period->period);
        $this->assertSame('monthly', $data->invoice_period->type);
        $this->assertSame('2026-02-25', $data->billing_date);
    }

    public function testPointOfInteractionLocationIsMapped(): void
    {
        $this->http_client->respondWith([
            'id' => 8,
            'point_of_interaction' => [
                'type' => 'CREDENTIAL_ON_FILE',
                'sub_type' => 'unscheduled',
                'location' => ['state_id' => 'MX-DIF', 'source' => 'collector'],
            ],
        ]);

        $payment = (new PaymentClient())->get(8);

        $location = $payment->point_of_interaction->location;
        $this->assertInstanceOf(Location::class, $location);
        $this->assertSame('MX-DIF', $location->state_id);
        $this->assertSame('collector', $location->source);
    }

    public function testPointOfInteractionWithoutLocationLeavesItNull(): void
    {
        $this->http_client->respondWith([
            'id' => 9,
            'point_of_interaction' => ['type' => 'CREDENTIAL_ON_FILE', 'sub_type' => 'recurring'],
        ]);

        $payment = (new PaymentClient())->get(9);

        $this->assertNull($payment->point_of_interaction->location ?? null);
    }

    public function testRequestLocationIsSentUnchanged(): void
    {
        $this->http_client->respondWith(['id' => 10]);
        $location = ['state_id' => 'AR-B', 'source' => 'payer'];

        (new PaymentClient())->create([
            'transaction_amount' => 10,
            'point_of_interaction' => [
                'type' => 'CREDENTIAL_ON_FILE',
                'sub_type' => 'recurring',
                'location' => $location,
                'transaction_data' => ['first_transaction' => false],
            ],
        ]);

        $body = json_decode($this->http_client->lastRequest()->getPayload(), true);
        $this->assertSame($location, $body['point_of_interaction']['location']);
    }

    public function testAssociativeCustomHeadersAreSentAsHeaderLines(): void
    {
        $this->http_client->respondWith(['id' => 4]);
        $options = new RequestOptions();
        $options->setCustomHeaders([
            'X-Expand-Response-Nodes' => 'gateway.reference',
            'X-Idempotency-Key' => 'map-key-123',
        ]);

        (new PaymentClient())->create(['transaction_amount' => 10], $options);

        $headers = $this->http_client->lastRequest()->getHeaders();
        $this->assertContains('X-Expand-Response-Nodes: gateway.reference', $headers);
        $this->assertNotContains('gateway.reference', $headers);
        $this->assertSame(['X-Idempotency-Key: map-key-123'], $this->headerLines($headers, 'X-Idempotency-Key'));
    }

    public function testListCustomHeadersKeepWorking(): void
    {
        $this->http_client->respondWith(['id' => 5]);
        $options = new RequestOptions();
        $options->setCustomHeaders([
            'X-Expand-Response-Nodes: gateway.reference',
            'X-Idempotency-Key: list-key-123',
        ]);

        (new PaymentClient())->create(['transaction_amount' => 10], $options);

        $headers = $this->http_client->lastRequest()->getHeaders();
        $this->assertSame('X-Expand-Response-Nodes: gateway.reference', $headers[0]);
        $this->assertSame('X-Idempotency-Key: list-key-123', $headers[1]);
        $this->assertSame(['X-Idempotency-Key: list-key-123'], $this->headerLines($headers, 'X-Idempotency-Key'));
    }

    public function testMixedCustomHeadersAreNormalized(): void
    {
        $this->http_client->respondWith(['id' => 6]);
        $options = new RequestOptions(null, null, [
            'X-Idempotency-Key: mixed-key-123',
            'X-Expand-Response-Nodes' => 'gateway.reference',
        ]);

        (new PaymentClient())->get(6, $options);

        $headers = $this->http_client->lastRequest()->getHeaders();
        $this->assertSame('X-Idempotency-Key: mixed-key-123', $headers[0]);
        $this->assertSame('X-Expand-Response-Nodes: gateway.reference', $headers[1]);
    }

    public function testAssociativeHeaderWithLineBreakIsRejected(): void
    {
        $this->http_client->respondWith(['id' => 7]);
        $options = new RequestOptions();
        $options->setCustomHeaders(['X-Expand-Response-Nodes' => "gateway.reference\r\nX-Injected: 1"]);

        $this->expectException(\InvalidArgumentException::class);
        (new PaymentClient())->get(7, $options);
    }

    /**
     * @return array<string,array{0:array<int|string,string>,1:string}>
     */
    public static function idempotencyKeyFormats(): array
    {
        return [
            'list line' => [['X-Idempotency-Key: k-list'], 'X-Idempotency-Key: k-list'],
            'capitalized map' => [['X-Idempotency-Key' => 'k-map'], 'X-Idempotency-Key: k-map'],
            'lowercase map' => [['x-idempotency-key' => 'k-lower'], 'x-idempotency-key: k-lower'],
            'descriptive key with full line' => [['idem' => 'X-Idempotency-Key: k-line'], 'X-Idempotency-Key: k-line'],
        ];
    }

    /** @param array<int|string,string> $custom_headers */
    #[DataProvider('idempotencyKeyFormats')]
    public function testCallerIdempotencyKeyIsUsedInEveryFormat(array $custom_headers, string $expected): void
    {
        $this->http_client->respondWith(['id' => 8]);

        (new PaymentClient())->create(['transaction_amount' => 10], new RequestOptions(null, null, $custom_headers));

        $headers = $this->http_client->lastRequest()->getHeaders();
        $this->assertSame([$expected], $this->headerLines($headers, 'X-Idempotency-Key'));
    }

    public function testHeaderLineValueWithStringKeyIsSentUnchanged(): void
    {
        $this->http_client->respondWith(['id' => 9]);
        $options = new RequestOptions(null, null, [
            'expand' => 'X-Expand-Response-Nodes: gateway.reference',
            'X-Platform-Id' => 'custom-platform',
        ]);

        (new PaymentClient())->get(9, $options);

        $headers = $this->http_client->lastRequest()->getHeaders();
        $this->assertSame('X-Expand-Response-Nodes: gateway.reference', $headers[0]);
        $this->assertSame(['X-Platform-Id: custom-platform'], $this->headerLines($headers, 'X-Platform-Id'));
        $this->assertEmpty($this->headerLines($headers, 'expand'));
    }

    /**
     * @return array<string,array{0:array<int|string,string>}>
     */
    public static function invalidKeyValueHeaders(): array
    {
        return [
            'empty name' => [[' ' => 'value']],
            'colon in name' => [['X-Bad:Name' => 'value']],
            'line break in name' => [["X-Bad\nName" => 'value']],
            'line break in value' => [['X-Expand-Response-Nodes' => "gateway.reference\nX-Injected 1"]],
            'line break in list line' => [["X-Expand-Response-Nodes: gateway.reference\r\nX-Injected: 1"]],
            'line break in header-line value' => [['expand' => "X-Expand-Response-Nodes: a\r\nX-Injected: 1"]],
        ];
    }

    public function testUrlValueWithStringKeyIsSentAsKeyValue(): void
    {
        $this->http_client->respondWith(['id' => 11]);
        $options = new RequestOptions(null, null, ['X-Callback' => 'https://example.com/hook']);

        (new PaymentClient())->get(11, $options);

        $headers = $this->http_client->lastRequest()->getHeaders();
        $this->assertSame(['X-Callback: https://example.com/hook'], $this->headerLines($headers, 'X-Callback'));
    }

    /** @param array<int|string,string> $custom_headers */
    #[DataProvider('invalidKeyValueHeaders')]
    public function testInvalidKeyValueHeaderIsRejectedOnSend(array $custom_headers): void
    {
        $options = new RequestOptions(null, null, $custom_headers);

        $this->expectException(\InvalidArgumentException::class);
        (new PaymentClient())->get(10, $options);
    }

    /** @return list<string> */
    private function headerLines(array $headers, string $name): array
    {
        return array_values(array_filter(
            $headers,
            fn($line) => stripos($line, $name . ':') === 0
        ));
    }
}
