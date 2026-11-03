<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

if (parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) !== '/api/mimir_stream' || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(404);
    echo '{"message":"Not found"}';

    return;
}

if ((int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 1_000_000) {
    http_response_code(413);
    echo '{"message":"JSON je prevelik."}';

    return;
}

$body = file_get_contents('php://input');

if ($body === false || strlen($body) > 1_000_000) {
    http_response_code(413);
    echo '{"message":"JSON je prevelik."}';

    return;
}

$request = curl_init('http://127.0.0.1:8000/api/mimir_stream');
curl_setopt_array($request, [
    CURLOPT_POST => true,
    CURLOPT_POSTFIELDS => $body,
    CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Accept: application/json'],
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_CONNECTTIMEOUT => 3,
    CURLOPT_TIMEOUT => 20,
    CURLOPT_PROXY => '',
]);

$response = curl_exec($request);
$status = curl_getinfo($request, CURLINFO_RESPONSE_CODE);
curl_close($request);

if ($response === false || $status === 0) {
    http_response_code(502);
    echo '{"message":"Mimir API trenutno nije dostupan."}';

    return;
}

http_response_code($status);
echo $response;
