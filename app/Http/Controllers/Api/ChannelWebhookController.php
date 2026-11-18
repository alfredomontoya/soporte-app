<?php

namespace App\Http\Controllers\Api;

use App\ChannelType;
use App\Http\Controllers\Controller;
use App\Services\Messaging\InboundMessageProcessor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Shared webhook behavior for Meta platforms.
 *
 * GET requests perform the `hub.challenge` subscription check. POST requests
 * validate `X-Hub-Signature-256` when an app secret is configured and then
 * hand the payload to the inbound processor.
 */
abstract class ChannelWebhookController extends Controller
{
    abstract protected function channel(): ChannelType;

    public function verify(Request $request): Response
    {
        $expectedToken = (string) config(
            "support.integrations.{$this->channel()->value}.verify_token",
            '',
        );

        $mode = $this->queryString($request, 'hub_mode')
            ?? $this->queryString($request, 'hub.mode');
        $token = $this->queryString($request, 'hub_verify_token')
            ?? $this->queryString($request, 'hub.verify_token');
        $challenge = $this->queryString($request, 'hub_challenge')
            ?? $this->queryString($request, 'hub.challenge');

        if ($expectedToken === ''
            || $mode !== 'subscribe'
            || $token === null
            || ! hash_equals($expectedToken, $token)
            || $challenge === null) {
            abort(403, 'Invalid webhook verification request.');
        }

        return response($challenge, 200)->header('Content-Type', 'text/plain');
    }

    public function receive(Request $request, InboundMessageProcessor $processor): JsonResponse
    {
        $secret = (string) config(
            "support.integrations.{$this->channel()->value}.app_secret",
            '',
        );

        $signatureValid = $secret !== '';

        if ($signatureValid && ! $this->signatureMatches($request, $secret)) {
            abort(403, 'Invalid webhook signature.');
        }

        $payload = json_decode($request->getContent(), true);

        if (! is_array($payload)) {
            abort(400, 'Invalid webhook payload.');
        }

        /** @var array<string, mixed> $payload */
        $processed = $processor->process($this->channel(), $payload, $signatureValid);

        return response()->json(['processed' => $processed]);
    }

    private function queryString(Request $request, string $key): ?string
    {
        $value = $request->query($key);

        return is_string($value) ? $value : null;
    }

    private function signatureMatches(Request $request, string $secret): bool
    {
        $header = $request->header('X-Hub-Signature-256');

        if (! is_string($header) || ! str_starts_with($header, 'sha256=')) {
            return false;
        }

        $expected = 'sha256='.hash_hmac('sha256', $request->getContent(), $secret);

        return hash_equals($expected, $header);
    }
}
