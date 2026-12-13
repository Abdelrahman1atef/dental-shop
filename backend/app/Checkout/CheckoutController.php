<?php

namespace App\Checkout;

use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * F03-API-007 to 009: preview, place, and the transfer screenshot.
 *
 * The buyer's customer comes from the session, never from the body, and the
 * address is validated here so the service only ever sees a complete one.
 */
final class CheckoutController
{
    private const array ADDRESS_FIELDS = ['recipient_name', 'mobile', 'street_details', 'region_code', 'delivery_notes'];

    private const int MAX_PROOF_BYTES = 5242880;

    public function __construct(private readonly CheckoutService $checkout) {}

    public function preview(Request $request): Response
    {
        $this->boundary($request);
        $this->jsonBody($request);
        $body = json_decode((string) $request->getContent(), true);
        abort_unless(is_array($body), 400);
        abort_unless(array_diff(array_keys($body), ['cart_version', 'payment_method', 'address']) === [], 422);

        $version = $body['cart_version'] ?? null;
        abort_unless(is_int($version) && $version >= 1, 422);
        $method = $body['payment_method'] ?? null;
        abort_unless(in_array($method, ['cod', 'online'], true), 422);
        $address = $this->address($body['address'] ?? null);

        $preview = $this->checkout->preview($this->customerId($request),
            ['cart_version' => $version, 'payment_method' => $method, 'address' => $address]);

        return response()->json(['status' => true, 'message' => '', 'data' => $preview], 200)
            ->header('Cache-Control', 'no-store');
    }

    public function place(Request $request): Response
    {
        $this->boundary($request);
        $this->jsonBody($request);
        $body = json_decode((string) $request->getContent(), true);
        abort_unless(is_array($body), 400);
        abort_unless(array_diff(array_keys($body),
            ['cart_version', 'quote_token', 'address', 'payment_method', 'payment_option']) === [], 422);

        $version = $body['cart_version'] ?? null;
        abort_unless(is_int($version) && $version >= 1, 422);
        $method = $body['payment_method'] ?? null;
        abort_unless(in_array($method, ['cod', 'online'], true), 422);
        // The rail he picked: a catalogue code, checked against the settlement class
        // in CheckoutService::paymentOption() before anything is written.
        $option = $body['payment_option'] ?? null;
        abort_unless(is_string($option) && preg_match('/\A[a-z_]{1,40}\z/', $option), 422);
        $token = $body['quote_token'] ?? null;
        abort_unless(is_string($token) && $token !== '' && strlen($token) <= 4096, 422);
        $address = $this->address($body['address'] ?? null);

        $result = $this->checkout->place($this->customerId($request),
            ['cart_version' => $version, 'payment_method' => $method, 'payment_option' => $option,
                'quote_token' => $token, 'address' => $address], $this->key($request));

        return $this->send($result);
    }

    public function uploadProof(Request $request, string $orderId): Response
    {
        abort_unless($request->query->all() === [], 400);
        abort_if($request->headers->has('X-Customer-Identity-Proof'), 400);
        abort_unless(preg_match('/\A[1-9][0-9]{0,19}\z/', $orderId) === 1, 404);
        abort_unless(count($request->headers->all('Content-Type')) === 1
            && str_starts_with((string) $request->header('Content-Type'), 'multipart/form-data'), 415);

        $file = $request->file('file');
        abort_unless($file instanceof UploadedFile && $file->isValid(), 422);
        abort_unless(array_diff(array_keys($request->allFiles()), ['file']) === [], 422);
        abort_if($file->getSize() > self::MAX_PROOF_BYTES, 413);
        abort_unless(in_array($file->getMimeType(), ['image/jpeg', 'image/png', 'image/webp'], true), 415);

        $result = $this->checkout->uploadProof($this->customerId($request), $orderId, $file, $this->key($request));

        return $this->send($result);
    }

    /** @param array{body:array,status:int,etag:string} $result */
    private function send(array $result): Response
    {
        $response = response()->json($result['body'], $result['status'])->header('Cache-Control', 'no-store');
        if ($result['etag'] !== '') {
            $response->header('ETag', $result['etag']);
        }

        return $response;
    }

    private function key(Request $request): string
    {
        $key = $request->header('Idempotency-Key');
        abort_unless(count($request->headers->all('Idempotency-Key')) === 1 && is_string($key)
            && preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/i', $key), 400);

        return strtolower($key);
    }

    /** @return array<string,string|null> */
    private function address(mixed $value): array
    {
        abort_unless(is_array($value), 422);
        abort_unless(array_diff(array_keys($value), self::ADDRESS_FIELDS) === [], 422);
        foreach (['recipient_name', 'mobile', 'street_details', 'region_code'] as $field) {
            abort_unless(array_key_exists($field, $value), 422);
        }
        $name = $value['recipient_name'];
        abort_unless(is_string($name) && $name === trim($name) && mb_strlen($name) >= 1 && mb_strlen($name) <= 180, 422);
        $street = $value['street_details'];
        abort_unless(is_string($street) && $street === trim($street) && mb_strlen($street) >= 1 && mb_strlen($street) <= 500, 422);
        $region = $value['region_code'];
        abort_unless(is_string($region) && mb_strlen($region) >= 1 && mb_strlen($region) <= 80, 422);
        $mobile = $value['mobile'];
        abort_unless(is_string($mobile) && preg_match('/\A(?:\+?201[0125][0-9]{8}|01[0125][0-9]{8})\z/', $mobile) === 1, 422);
        $notes = $value['delivery_notes'] ?? null;
        abort_unless($notes === null || (is_string($notes) && $notes === trim($notes) && mb_strlen($notes) <= 500), 422);

        return ['recipient_name' => $name, 'mobile' => $this->mobile($mobile), 'street_details' => $street,
            'region_code' => $region, 'delivery_notes' => $notes];
    }

    /** One shape in storage: the country code and the national number. */
    private function mobile(string $mobile): string
    {
        $digits = ltrim($mobile, '+');
        if (str_starts_with($digits, '0')) {
            $digits = '20'.substr($digits, 1);
        }

        return $digits;
    }

    private function boundary(Request $request): void
    {
        abort_unless($request->query->all() === [], 400);
        abort_if($request->headers->has('X-Customer-Identity-Proof'), 400);
    }

    private function jsonBody(Request $request): void
    {
        abort_unless(count($request->headers->all('Content-Type')) === 1
            && preg_match('/\Aapplication\/json(?:\s*;\s*charset=utf-8)?\z/i', (string) $request->header('Content-Type')), 415);
    }

    private function customerId(Request $request): string
    {
        $session = $request->attributes->get('customerSession');
        abort_unless($session !== null, 401);

        return (string) DB::table('customer_web_sessions')->where('handle_hash', $session->handle_hash)->value('customer_id');
    }
}
