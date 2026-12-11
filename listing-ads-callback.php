<?php
// Flutterwave redirect target. Never trust the query string: always verify server-side.
require_once __DIR__ . '/core/bootstrap.php';
require_once __DIR__ . '/includes/listing-ads-config.php';

Auth::requireRole(['agent', 'agency_owner']);
$userId = (int)Auth::user()['id'];
$pdo = db();

function laDone(string $type, string $msg): void {
  $_SESSION['la_flash'] = ['type' => $type, 'msg' => $msg];
  header('Location: listing-ads.php'); exit;
}

$txRef = $_GET['tx_ref'] ?? '';
$txId  = preg_replace('/\D/', '', $_GET['transaction_id'] ?? '');
if (($_GET['status'] ?? '') === 'cancelled') {
  $pdo->prepare("UPDATE listing_page_ads SET status='failed' WHERE tx_ref=? AND user_id=? AND status='pending'")->execute([$txRef, $userId]);
  laDone('warning', 'Payment was cancelled.');
}

$st = $pdo->prepare("SELECT * FROM listing_page_ads WHERE tx_ref=? AND user_id=?");
$st->execute([$txRef, $userId]);
$ad = $st->fetch(PDO::FETCH_ASSOC);
if (!$ad) laDone('danger', 'Payment record not found.');
if ($ad['status'] === 'active') laDone('success', 'Your ad is already live.');
if ($ad['status'] === 'queued') laDone('success', 'Your ad is already queued and goes live on ' . date('M j, Y, g:i A', strtotime((string)$ad['starts_at'])) . '.');
if ($ad['status'] === 'refund_due') laDone('warning', 'Your payment was received but needs attention. Contact support with reference ' . $ad['tx_ref'] . '.');
if (!$txId) laDone('danger', 'Payment could not be verified.');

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
  $pdo->prepare("UPDATE listing_page_ads SET status='failed' WHERE id=? AND status='pending'")->execute([$ad['id']]);
  laDone('danger', 'Payment was not successful. You have not been charged for an ad.');
}

// The property's purpose decides which slot pool this ad belongs to
$st = $pdo->prepare("SELECT listing_purpose FROM properties WHERE id=?");
$st->execute([$ad['property_id']]);
$purpose = (string)$st->fetchColumn();

// Serialise everyone paying for the same purpose, so two payments can never get the same slot
if (!listingAdLock($pdo, $purpose)) {
  laDone('warning', 'Payment received, but we could not place your ad just now. Please contact support with reference ' . $ad['tx_ref'] . '.');
}

$flash = ['danger', 'Could not activate your ad. Please contact support with reference ' . $ad['tx_ref'] . '.'];
try {
  $pdo->beginTransaction();

  // Re-read inside the lock (a double callback must not activate twice)
  $cur = $pdo->prepare("SELECT status, starts_at FROM listing_page_ads WHERE id=? FOR UPDATE");
  $cur->execute([$ad['id']]);
  $row = $cur->fetch(PDO::FETCH_ASSOC);

  if ($row && in_array($row['status'], ['active', 'queued'], true)) {
    $pdo->commit();
    $flash = ['success', $row['status'] === 'active' ? 'Your ad is already live.' : 'Your ad is already queued.'];
  } elseif (listingAdPropertyBusy($pdo, (int)$ad['property_id'], (int)$ad['id'])) {
    // Paid twice for one property (e.g. two tabs). Keep the money trail; admin handles it.
    $pdo->prepare("UPDATE listing_page_ads SET status='refund_due', flw_transaction_id=?, paid_at=NOW() WHERE id=?")->execute([$txId, $ad['id']]);
    $pdo->commit();
    $flash = ['warning', 'This property already has an ad running or queued, so this payment was not applied. Contact support with reference ' . $ad['tx_ref'] . '.'];
  } else {
    // A free slot => start now. All slots taken => start when the nearest one frees up.
    [$start, $now] = listingAdNextStart($pdo, $purpose, (int)$ad['id']);
    $immediate = strtotime($start) <= strtotime($now);

    $up = $pdo->prepare(
      "UPDATE listing_page_ads
          SET status = ?, flw_transaction_id = ?, paid_at = NOW(),
              starts_at = ?, ends_at = DATE_ADD(?, INTERVAL duration_days DAY),
              live_notified_at = ?
        WHERE id = ? AND status IN ('pending','failed')"
    );
    $up->execute([
      $immediate ? 'active' : 'queued',
      $txId,
      $start,
      $start,
      $immediate ? $now : null,      // live now => no "now live" email later
      $ad['id'],
    ]);
    $pdo->commit();

    if ($up->rowCount() < 1) {
      $flash = ['danger', 'Could not activate your ad. Please contact support with reference ' . $ad['tx_ref'] . '.'];
    } elseif ($immediate) {
      $flash = ['success', 'Payment confirmed. Your banner is now live on the Browse Properties page!'];
    } else {
      $flash = ['success', 'Payment confirmed. Your ad is queued and will go live automatically on ' . date('M j, Y, g:i A', strtotime($start)) . '. We will email you when it is live.'];
    }
  }
} catch (Throwable $e) {
  if ($pdo->inTransaction()) $pdo->rollBack();
  error_log('listing-ads-callback failed (' . $ad['tx_ref'] . '): ' . $e->getMessage());
} finally {
  listingAdUnlock($pdo, $purpose);
}

laDone($flash[0], $flash[1]);   // exit() skips finally blocks, so redirect only after unlocking