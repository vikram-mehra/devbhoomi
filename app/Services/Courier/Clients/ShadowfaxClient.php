<?php

namespace App\Services\Courier\Clients;

use App\Services\Courier\Exceptions\ShipmentCreationException;
use App\Services\Courier\Support\CourierHttp;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

class ShadowfaxClient
{
    /** @var array<string, mixed> */
    protected array $config;

    public function __construct(array $config)
    {
        $this->config = $config;
    }

    public function token(): string
    {
        return trim((string) ($this->config['api_token'] ?? ''));
    }

    public function baseUrl(): string
    {
        return rtrim((string) ($this->config['api_url'] ?? 'https://dale.shadowfax.in'), '/');
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function createOrder(array $payload): array
    {
        $this->assertReady();

        $response = $this->http()->post($this->baseUrl().'/api/v3/clients/orders/', $payload);
        CourierHttp::assertSuccessful($response, 'Shadowfax shipment');

        $json = $this->json($response);
        if ($this->looksFailed($json)) {
            throw new ShipmentCreationException($this->errorMessage($json) ?: 'Shadowfax rejected the shipment.');
        }

        return $json;
    }

    /**
     * @return array<string, mixed>
     */
    public function track(string $awb): array
    {
        $this->assertReady();

        $response = $this->http()->get($this->baseUrl().'/api/v4/clients/orders/'.rawurlencode($awb).'/track/');
        CourierHttp::assertSuccessful($response, 'Shadowfax tracking');

        return $this->json($response);
    }

    /**
     * @return array<string, mixed>
     */
    public function cancel(string $awb): array
    {
        $this->assertReady();

        $response = $this->http()->post($this->baseUrl().'/api/v3/clients/orders/cancel/', [
            'awb_number' => $awb,
        ]);
        CourierHttp::assertSuccessful($response, 'Shadowfax cancel');

        return $this->json($response);
    }

    /**
     * @return array<string, mixed>
     */
    public function serviceability(string $pickupPincode, string $dropPincode): array
    {
        $this->assertReady();

        $response = $this->http()->get($this->baseUrl().'/api/v3/clients/serviceability', [
            'pickup_pincode' => $pickupPincode,
            'drop_pincode' => $dropPincode,
        ]);
        CourierHttp::assertSuccessful($response, 'Shadowfax serviceability');

        return $this->json($response);
    }

    /**
     * @return array<string, mixed>
     */
    public function packingSlip(string $awb): array
    {
        $this->assertReady();

        $response = $this->http()->get($this->baseUrl().'/api/v3/clients/orders/'.rawurlencode($awb).'/label');
        CourierHttp::assertSuccessful($response, 'Shadowfax label');

        return $this->json($response);
    }

    protected function http(): PendingRequest
    {
        return Http::timeout((int) ($this->config['timeout'] ?? 30))
            ->acceptJson()
            ->asJson()
            ->withHeaders([
                'Authorization' => 'Token '.$this->token(),
            ]);
    }

    protected function assertReady(): void
    {
        if ($this->token() === '') {
            throw new ShipmentCreationException('Shadowfax API token is not configured.');
        }
        if ($this->baseUrl() === '') {
            throw new ShipmentCreationException('Shadowfax API URL is not configured.');
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function json(Response $response): array
    {
        $json = $response->json();

        return is_array($json) ? $json : [];
    }

    /**
     * @param  array<string, mixed>  $json
     */
    protected function looksFailed(array $json): bool
    {
        if (array_key_exists('success', $json) && $json['success'] === false) {
            return true;
        }

        $message = strtolower((string) ($json['message'] ?? $json['status'] ?? ''));
        // Shadowfax returns HTTP 200 with message "Failure" for rejected orders.
        if (in_array($message, ['fail', 'failed', 'failure', 'error'], true)) {
            return true;
        }

        $code = $json['responseCode'] ?? $json['response_code'] ?? $json['status_code'] ?? null;
        if (is_numeric($code) && (int) $code >= 400) {
            return true;
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $json
     */
    protected function errorMessage(array $json): string
    {
        $hint = CourierHttp::errorHint($json);
        if ($hint !== '') {
            return $hint;
        }

        $nested = data_get($json, 'errors.0') ?: data_get($json, 'data.message');
        if (is_string($nested) && trim($nested) !== '') {
            return trim($nested);
        }

        return '';
    }
}
