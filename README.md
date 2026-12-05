# duworks/send

Send email, SMS, WhatsApp and one-time codes with [DuSend](https://send.duworks.xyz) from PHP 8.1+. Uses curl; no other packages.

```sh
composer require duworks/send
```

```php
use DuWorks\Send\DuSend;
use DuWorks\Send\DuSendException;

$dusend = new DuSend(getenv('DUSEND_API_KEY'));

try {
    $email = $dusend->emails->send([
        'from' => 'Your shop <hello@yourshop.ng>', // a verified domain
        'to' => 'ada@example.com',
        'subject' => 'Your order has shipped',
        'html' => '<p>It’s on its way.</p>',
    ], 'order-1042-shipped'); // optional idempotency key: safe to retry
    echo $email['id'];
} catch (DuSendException $e) {
    echo $e->status . ' ' . $e->errorCode . ': ' . $e->getMessage();
}

$dusend->emails->batch([...]);            // up to 100
$dusend->emails->get($id);
$dusend->messages->send(['channel' => 'sms', 'to' => '08031234567', 'text' => 'Your code is 4821']);
$code = $dusend->codes->send(['channel' => 'email', 'to' => 'ada@example.com']);
$dusend->codes->check($code['id'], '123456');
$dusend->domains->create('yourshop.ng');
$dusend->suppressions->add('left@example.com');
```

## Webhooks

```php
use DuWorks\Send\Webhook;

$ok = Webhook::verify($_SERVER['HTTP_DUWORKS_SIGNATURE'] ?? null, file_get_contents('php://input'), getenv('DUSEND_WEBHOOK_SECRET'));
if (!$ok) { http_response_code(400); exit; }
```

Full docs: https://send.duworks.xyz/docs
