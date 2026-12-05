<?php

declare(strict_types=1);

namespace DuWorks\Send\Tests;

use DuWorks\Send\DuSend;
use DuWorks\Send\DuSendException;
use DuWorks\Send\Webhook;
use PHPUnit\Framework\TestCase;

final class DuSendTest extends TestCase
{
    /** @return array{0: DuSend, 1: \ArrayObject} */
    private function client(int $status, array $answer): array
    {
        $calls = new \ArrayObject();
        $ds = new DuSend('dw_live_x', ['transport' => function (string $m, string $url, array $h, ?string $body) use ($calls, $status, $answer) {
            $calls[] = compact('m', 'url', 'h', 'body');
            return [$status, json_encode($answer)];
        }]);
        return [$ds, $calls];
    }

    public function testSendsEmailWithKeyListsAndIdempotencyKey(): void
    {
        [$ds, $calls] = $this->client(201, ['data' => ['id' => 'e1', 'last_event' => 'sent']]);
        $email = $ds->emails->send(['from' => 'Shop <hi@shop.ng>', 'to' => 'ada@x.test', 'subject' => 'Hi', 'text' => 'Hi'], 'order-1');
        $this->assertSame('e1', $email['id']);
        $this->assertSame('POST', $calls[0]['m']);
        $this->assertSame('https://api.duworks.xyz/v1/emails', $calls[0]['url']);
        $this->assertSame('Bearer dw_live_x', $calls[0]['h']['Authorization']);
        $this->assertSame('order-1', $calls[0]['h']['Idempotency-Key']);
        $this->assertSame(['ada@x.test'], json_decode($calls[0]['body'], true)['to']);
    }

    public function testListKeepsHasMoreAndPathsAreEncoded(): void
    {
        [$ds, $calls] = $this->client(200, ['data' => [], 'has_more' => true]);
        $this->assertTrue($ds->emails->list(5)['has_more']);
        $this->assertSame('https://api.duworks.xyz/v1/emails?limit=5', $calls[0]['url']);
        $ds->suppressions->remove('a+b@x.test');
        $this->assertSame('https://api.duworks.xyz/v1/suppressions/a%2Bb%40x.test', $calls[1]['url']);
        $ds->codes->check('c1', '123456');
        $this->assertSame('{"code":"123456"}', $calls[2]['body']);
    }

    public function testErrorsBecomeExceptions(): void
    {
        [$ds] = $this->client(403, ['error' => ['message' => 'Verify your domain first.', 'code' => 'domain_not_verified']]);
        try {
            $ds->emails->send(['from' => 'a@b.c', 'to' => 'x@y.z', 'subject' => 's', 'text' => 't']);
            $this->fail('expected an exception');
        } catch (DuSendException $e) {
            $this->assertSame(403, $e->status);
            $this->assertSame('domain_not_verified', $e->errorCode);
            $this->assertSame('Verify your domain first.', $e->getMessage());
        }
    }

    public function testWebhookSignature(): void
    {
        $body = '{"type":"email.delivered"}';
        $t = 1800000000;
        $header = 't=' . $t . ',v1=' . hash_hmac('sha256', $t . '.' . $body, 'whsec_test');
        $this->assertTrue(Webhook::verify($header, $body, 'whsec_test', 300, $t + 10));
        $this->assertFalse(Webhook::verify($header, $body . ' ', 'whsec_test', 300, $t + 10));
        $this->assertFalse(Webhook::verify($header, $body, 'whsec_test', 300, $t + 301));
        $this->assertFalse(Webhook::verify(null, $body, 'whsec_test'));
    }
}
