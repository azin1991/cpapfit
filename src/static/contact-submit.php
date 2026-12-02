<?php
// Contact form handler: emails the message to the clinic the visitor chose. Answers with JSON for js/site.js.
// The only PHP on the site. Needs PHP 7.4+ and the server's mail() (Plesk's local mail server).

const CLINICS = [
    'Downtown Toronto' => 'support@cpapfit.ca',
    'Richmond Hill' => 'supportrh@cpapfit.ca',
];
const FROM = 'noreply@cpapfit.ca';
const MAX_PER_HOUR = 5; // per visitor IP

header('Content-Type: application/json; charset=utf-8');
header('X-Robots-Tag: noindex');

function reply(bool $ok, int $status = 200): void {
    http_response_code($status);
    echo json_encode(['ok' => $ok]);
    exit;
}

function field(string $name, int $max): string {
    $value = trim((string) ($_POST[$name] ?? ''));
    return mb_substr($value, 0, $max, 'UTF-8');
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') reply(false, 405);

// Spam trap: people never see this field, bots fill it in. Pretend it worked.
if (field('website', 200) !== '') reply(true);

// No line breaks in values that go near mail headers.
$name = str_replace(["\r", "\n"], ' ', field('name', 100));
$email = field('email', 150);
$phone = str_replace(["\r", "\n"], ' ', field('phone', 30));
$location = field('location', 50);
$message = field('message', 3000);

if ($name === '' || $message === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) reply(false, 422);
if (!isset(CLINICS[$location])) $location = 'Downtown Toronto';

// Simple rate limit: a file of recent send times per IP in the server's temp folder.
$log = sys_get_temp_dir() . '/cpapfit-contact-' . hash('sha256', $_SERVER['REMOTE_ADDR'] ?? '') . '.txt';
$recent = array_filter(
    is_file($log) ? array_map('intval', file($log, FILE_IGNORE_NEW_LINES)) : [],
    fn ($t) => $t > time() - 3600
);
if (count($recent) >= MAX_PER_HOUR) reply(false, 429);

$page = strpos($_SERVER['HTTP_REFERER'] ?? '', '/zh/') !== false ? 'Chinese (中文)' : 'English';
$body = "New message from the cpapfit.ca contact form.\n\n"
    . "Name: $name\n"
    . "Email: $email\n"
    . 'Phone: ' . ($phone !== '' ? $phone : '(not given)') . "\n"
    . "Location: $location\n"
    . "Website language: $page\n\n"
    . "Message:\n$message\n\n"
    . "Reply to this email to answer the patient.\n";
// Base64-encoded subject: safe for Chinese names and can't inject headers.
$subject = '=?UTF-8?B?' . base64_encode("Website message ($location): $name") . '?=';
$headers = implode("\r\n", [
    'From: CPAP Fit website <' . FROM . '>',
    "Reply-To: $email",
    'MIME-Version: 1.0',
    'Content-Type: text/plain; charset=UTF-8',
    'Content-Transfer-Encoding: 8bit',
]);

if (!mail(CLINICS[$location], $subject, $body, $headers, '-f' . FROM)) reply(false, 500);

$recent[] = time();
@file_put_contents($log, implode("\n", $recent), LOCK_EX);
reply(true);
