<?php
// Flutterwave redirect target. Never trust the query string: always verify server-side.
require_once __DIR__ . '/core/bootstrap.php';
require_once __DIR__ . '/includes/home-ads-config.php';

Auth::requireRole(['agent', 'agency_owner']);
$userId = (int)Auth::user()['id'];
$pdo = db();

function haDone(string $type, string $msg): void {
  $_SESSION['ha_flash'] = ['type' => $type, 'msg' => $msg];
  header('Location: home-ads.php'); exit;
}

$fmtWhen = static fn(string $dt): string => date('d M Y, g:i A', strtotime($dt));

$txRef = $_GET['tx_ref'] ?? '';
$txId  = preg_replace('/\D/', '', $_GET['transaction_id'] ?? '');
if (($_GET['status'] ?? '') === 'cancelled') {
  $pdo->prepare("UPDATE home_page_ads SET status='failed' WHERE tx_ref=? AND user_id=? AND status='pending'")->execute([$txRef, $userId]);
  haDone('warning', 'Payment was cancelled.');
}

$st = $pdo->prepare("SELECT * FROM home_page_ads WHERE tx_ref=? AND user_id=?");
$st->execute([$txRef, $userId]);
$ad = $st->fetch(PDO::FETCH_ASSOC);
if (!$ad) haDone('danger', 'Payment record not found.');

if (in_array($ad['status'], ['active', 'queued'], true)) {
  $nowDb = (string)$pdo->query('SELECT NOW()')->fetchColumn();
  haDone('success', ($ad['status'] === 'queued' && $ad['starts_at'] > $nowDb)
    ? 'Your ad is already secured and goes live on ' . $fmtWhen($ad['starts_at']) . '.'
    : 'Your ad is already live.');
}
if (!$txId) haDone('danger', 'Payment could not be verified.');

$ch = curl_init("https://api.flutterwave.com/v3/transactions/{$txId}/verify");
curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30,
  CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . FLW_SECRET_KEY]]);
$res = json_decode((string)curl_exec($ch), true);
curl_close($ch);

$d = $res['data'] ?? [];
$ok = ($res['status'] ?? '') === 'success'
  && ($d['status'] ?? '') === 'successful'
  && ($d['tx_ref'] ?? '') === $ad['tx_ref']
  && ($d['currency'] ?? '') === 'NGN'
  && (float)($d['amount'] ?? 0) >= (float)$ad['amount'];

if (!$ok) {
  $pdo->prepare("UPDATE home_page_ads SET status='failed' WHERE id=? AND status='pending'")->execute([$ad['id']]);
  haDone('danger', 'Payment was not successful. You have not been charged for an ad.');
}

// Fix the real dates under a per-spot lock so two payers can never take the same opening.
$lockName = 'hpa_spot_' . $ad['spot'];
$lk = $pdo->prepare('SELECT GET_LOCK(?, 10)');
$lk->execute([$lockName]);
if ((int)$lk->fetchColumn() !== 1) {
  haDone('warning', 'We are processing other bookings. Please refresh this page in a moment to finish (reference ' . $ad['tx_ref'] . ').');
}

$updated = false;
$goLive = false;
$start = '';
try {
  [$start, $now] = homeAdNextStart($pdo, $ad['spot']);
  $goLive = $start <= $now;

  $up = $pdo->prepare("UPDATE home_page_ads
    SET status = ?, flw_transaction_id = ?, paid_at = NOW(), starts_at = ?,
        ends_at = DATE_ADD(?, INTERVAL duration_days DAY), live_notified_at = ?
    WHERE id = ? AND status IN ('pending','failed')");
  $up->execute([$goLive ? 'active' : 'queued', $txId, $start, $start, $goLive ? $now : null, $ad['id']]);
  $updated = $up->rowCount() > 0;
} catch (Throwable $e) {
  error_log('home-ads-callback failed: ' . $e->getMessage());
} finally {
  $pdo->prepare('SELECT RELEASE_LOCK(?)')->execute([$lockName]);
}

if (!$updated) haDone('danger', 'Could not activate your ad. Please contact support with reference ' . $ad['tx_ref'] . '.');

haDone('success', $goLive
  ? 'Payment confirmed. Your ad is now live on the homepage!'
  : 'Payment confirmed. Your spot is secured and your ad goes live on ' . $fmtWhen($start) . '. We will email you when it does.');