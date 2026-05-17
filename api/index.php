<?php

declare(strict_types=1);

$upstreamBaseUrl = 'https://car-api.arabfit.me';
$requestUri = $_SERVER['REQUEST_URI'] ?? '/api';
$path = parse_url($requestUri, PHP_URL_PATH) ?: '/api';
$queryString = $_SERVER['QUERY_STRING'] ?? '';
$apiPath = preg_replace('#^/api#', '', $path);
$targetUrl = rtrim($upstreamBaseUrl, '/') . $apiPath;

if ($queryString !== '') {
    $targetUrl .= '?' . $queryString;
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$incomingHeaders = function_exists('getallheaders') ? getallheaders() : [];
$forwardHeaders = [];

foreach ($incomingHeaders as $name => $value) {
    $headerName = strtolower((string) $name);

    if (in_array($headerName, ['host', 'content-length', 'accept-encoding'], true)) {
        continue;
    }

    $forwardHeaders[] = $name . ': ' . $value;
}

$authorizationHeader = $_SERVER['HTTP_AUTHORIZATION'] ?? '';

if (
    $authorizationHeader !== '' &&
    !array_filter($forwardHeaders, static fn (string $header): bool => stripos($header, 'Authorization:') === 0)
) {
    $forwardHeaders[] = 'Authorization: ' . $authorizationHeader;
}

$body = file_get_contents('php://input');
$ch = curl_init($targetUrl);

curl_setopt_array($ch, [
    CURLOPT_CUSTOMREQUEST => $method,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_FOLLOWLOCATION => false,
    CURLOPT_HEADER => true,
    CURLOPT_HTTPHEADER => $forwardHeaders,
    CURLOPT_TIMEOUT => 30,
]);

if ($method !== 'GET' && $method !== 'HEAD' && $body !== false && $body !== '') {
    curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
}

$response = curl_exec($ch);

if ($response === false) {
    http_response_code(502);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(
        [
            'success' => false,
            'message' => 'API proxy request failed.',
            'error' => curl_error($ch),
        ],
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    );
    curl_close($ch);
    exit;
}

$statusCode = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
$headerSize = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
$rawHeaders = substr($response, 0, $headerSize);
$responseBody = substr($response, $headerSize);

curl_close($ch);

http_response_code($statusCode);

$headerLines = preg_split("/\r\n|\n|\r/", trim($rawHeaders)) ?: [];

foreach ($headerLines as $headerLine) {
    if ($headerLine === '' || stripos($headerLine, 'HTTP/') === 0) {
        continue;
    }

    [$headerName] = explode(':', $headerLine, 2);
    $normalizedHeaderName = strtolower(trim($headerName));

    if (in_array($normalizedHeaderName, ['transfer-encoding', 'content-length', 'connection'], true)) {
        continue;
    }

    header($headerLine, false);
}

echo $responseBody;
