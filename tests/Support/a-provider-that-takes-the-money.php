<?php

/**
 * A payment provider of the tests, beside a served world: it takes what it is asked to take and moves no money, because there is none.
 *
 * It answers the two questions PayTabs answers (`payment/request`, `payment/query`) and shows the page a customer pays on, which sends the browser back the
 * way PayTabs does: with a form signed over its fields. `scripts/ci/serve-a-world.sh` starts it on 127.0.0.1 when the world names a port for it, and hands it
 * the key the world drew for itself. The platform reaches it through the address stored in the gateway's own row, as it reaches the real one.
 */
$path = (string) parse_url((string) $_SERVER['REQUEST_URI'], PHP_URL_PATH);
$asked = json_decode((string) file_get_contents('php://input'), true) ?: [];
$kept = static fn (string $reference): string => getenv('STAND_IN_PROVIDER_FOLDER') . '/' . preg_replace('/[^A-Za-z0-9]/', '', $reference) . '.json';

if ($path === '/payment/request') {
    $reference = 'TST' . bin2hex(random_bytes(6));
    file_put_contents($kept($reference), json_encode($asked));
    header('Content-Type: application/json');
    echo json_encode(['tran_ref' => $reference, 'redirect_url' => "http://{$_SERVER['HTTP_HOST']}/page/{$reference}"]);

    return true;
}

$reference = $path === '/payment/query' ? (string) ($asked['tran_ref'] ?? '') : basename($path);
$sale = is_file($kept($reference)) ? json_decode((string) file_get_contents($kept($reference)), true) : null;
if ($sale === null) {
    http_response_code(404);

    return true;
}

if ($path === '/payment/query') {
    header('Content-Type: application/json');
    echo json_encode([
        'tran_ref' => $reference, 'tran_type' => 'Sale', 'cart_id' => $sale['cart_id'], 'cart_description' => $sale['cart_description'],
        'cart_currency' => $sale['cart_currency'], 'cart_amount' => (string) $sale['cart_amount'],
        'tran_currency' => $sale['cart_currency'], 'tran_total' => (string) $sale['cart_amount'],
        'payment_result' => ['response_status' => 'A', 'response_code' => '831000', 'response_message' => 'Authorised'],
    ]);

    return true;
}

$form = ['cartId' => $sale['cart_id'], 'respMessage' => 'Authorised', 'respStatus' => 'A', 'tranRef' => $reference];
$form['signature'] = hash_hmac('sha256', http_build_query($form), (string) getenv('STAND_IN_PROVIDER_KEY'));

header('Content-Type: text/html; charset=utf-8');
echo '<!doctype html><title>A provider of the tests</title><p>' . htmlspecialchars($sale['cart_amount'] . ' ' . $sale['cart_currency'], ENT_QUOTES) . '</p>';
echo '<form method="post" action="' . htmlspecialchars((string) $sale['return'], ENT_QUOTES) . '">';
foreach ($form as $name => $value) {
    echo '<input type="hidden" name="' . $name . '" value="' . htmlspecialchars((string) $value, ENT_QUOTES) . '">';
}
echo '<button>Pay</button></form><script>document.forms[0].submit()</script>';

return true;
