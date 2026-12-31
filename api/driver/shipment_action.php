<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers.php';
require_once __DIR__ . '/../workflow.php';

require_method('POST');
$user = require_role('driver');
$driver = get_driver_by_user_id((int)$user['id']);
if (!$driver) json_error('Driver profile not found.', 404);

$pdo = db();
$contentType = $_SERVER['CONTENT_TYPE'] ?? '';
$isMultipart = stripos($contentType, 'multipart/form-data') !== false;

if ($isMultipart) {
    require_csrf(null); // will read from header
    $shipmentId = int_field($_POST['shipment_id'] ?? 0, 0);
    $action = str_field($_POST['action'] ?? '', 30);
    $note = str_field($_POST['note'] ?? '', 255);
    $otp = str_field($_POST['otp'] ?? '', 10);
    $lat = isset($_POST['lat']) ? float_field($_POST['lat'], 0) : null;
    $lng = isset($_POST['lng']) ? float_field($_POST['lng'], 0) : null;
} else {
    $body = get_json_body();
    require_csrf($body);
    $shipmentId = int_field($body['shipment_id'] ?? 0, 0);
    $action = str_field($body['action'] ?? '', 30);
    $note = str_field($body['note'] ?? '', 255);
    $otp = str_field($body['otp'] ?? '', 10);
    $lat = array_key_exists('lat', $body) ? float_field($body['lat'], 0) : null;
    $lng = array_key_exists('lng', $body) ? float_field($body['lng'], 0) : null;
}

if ($shipmentId <= 0) json_error('Shipment ID is required.', 422);

$allowedActions = ['picked_up','in_transit','out_for_delivery','delivered'];
if (!in_array($action, $allowedActions, true)) json_error('Invalid action.', 422);

$targetStatus = match($action) {
    'picked_up' => 'PICKED_UP',
    'in_transit' => 'IN_TRANSIT',
    'out_for_delivery' => 'OUT_FOR_DELIVERY',
    'delivered' => 'DELIVERED',
};

$pdo->beginTransaction();
try {
    $stmt = $pdo->prepare("SELECT s.* FROM shipments s WHERE s.id = ? AND s.driver_id = ? FOR UPDATE");
    $stmt->execute([$shipmentId, (int)$driver['id']]);
    $shipment = $stmt->fetch();
    if (!$shipment) {
        $pdo->rollBack();
        json_error('Shipment not found or not assigned to you.', 404);
    }

    $current = $shipment['status'];
    if (!can_transition($current, $targetStatus)) {
        $pdo->rollBack();
        json_error("Invalid status transition: {$current} -> {$targetStatus}.", 409);
    }

    $photoPath = $shipment['delivery_photo_path'];
    if ($targetStatus === 'DELIVERED') {
        $otp = preg_replace('/\D/', '', $otp ?? '');
        if (!$otp || !hash_equals((string)$shipment['delivery_otp'], (string)$otp)) {
            $pdo->rollBack();
            json_error('Invalid delivery OTP.', 422);
        }
        // Optional photo upload
        if ($isMultipart && isset($_FILES['photo']) && is_array($_FILES['photo']) && (int)$_FILES['photo']['error'] !== UPLOAD_ERR_NO_FILE) {
            $file = $_FILES['photo'];
            if ((int)$file['error'] !== UPLOAD_ERR_OK) {
                $pdo->rollBack();
                json_error('Photo upload failed.', 400);
            }
            $maxBytes = (int)(app_config()['uploads']['max_bytes'] ?? 2097152);
            if ((int)$file['size'] > $maxBytes) {
                $pdo->rollBack();
                json_error('Photo is too large (max 2MB).', 422);
            }
            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mime = $finfo->file($file['tmp_name']) ?: '';
            $allowed = app_config()['uploads']['allowed_mime'] ?? ['image/jpeg','image/png','image/webp'];
            if (!in_array($mime, $allowed, true)) {
                $pdo->rollBack();
                json_error('Invalid photo type. Use JPG, PNG, or WEBP.', 422);
            }
            $ext = match($mime) { 'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', default => 'bin' };
            $name = 'proof_' . $shipmentId . '_' . bin2hex(random_bytes(8)) . '.' . $ext;
            $destDir = realpath(__DIR__ . '/../../uploads/proofs') ?: (__DIR__ . '/../../uploads/proofs');
            if (!is_dir($destDir)) mkdir($destDir, 0777, true);
            $dest = $destDir . DIRECTORY_SEPARATOR . $name;
            if (!move_uploaded_file($file['tmp_name'], $dest)) {
                $pdo->rollBack();
                json_error('Could not save photo.', 500);
            }
            $photoPath = 'uploads/proofs/' . $name;
        }
    }

    $set = "status = ?, updated_at = NOW()";
    $params = [$targetStatus];
    if ($targetStatus === 'PICKED_UP') { $set .= ", picked_up_at = NOW()"; }
    if ($targetStatus === 'DELIVERED') { $set .= ", delivered_at = NOW(), delivery_photo_path = ?"; $params[] = $photoPath; }

    $params[] = $shipmentId;
    $params[] = (int)$driver['id'];
    // Conditional update to prevent race
    $upd = $pdo->prepare("UPDATE shipments SET $set WHERE id = ? AND driver_id = ? AND status = ?");
    $params[] = $current;
    $upd->execute($params);
    if ($upd->rowCount() !== 1) {
        $pdo->rollBack();
        json_error('Status update failed (shipment may have changed).', 409);
    }

    $logNote = $note ?: match($targetStatus) {
        'PICKED_UP' => 'Pickup confirmed by driver',
        'IN_TRANSIT' => 'Shipment in transit',
        'OUT_FOR_DELIVERY' => 'Out for delivery',
        'DELIVERED' => 'Delivered (OTP verified)',
        default => 'Status updated',
    };

    $track = $pdo->prepare('INSERT INTO tracking (shipment_id, status, note, lat, lng, actor_user_id) VALUES (?, ?, ?, ?, ?, ?)');
    $track->execute([$shipmentId, $targetStatus, $logNote, $lat, $lng, (int)$user['id']]);

    // Notify customer and transporter
    $trackingId = $shipment['tracking_id'];
    $msg = "Shipment {$trackingId} is now " . shipment_status_label($targetStatus) . ".";
    notify_user((int)$shipment['customer_id'], 'shipment_status', 'Shipment update', $msg, $shipmentId);
    emit_event((int)$shipment['customer_id'], 'shipment.status', ['shipment_id'=>$shipmentId,'tracking_id'=>$trackingId,'status'=>$targetStatus], $shipmentId);

    // transporter user
    $tStmt = $pdo->prepare('SELECT user_id FROM transporters WHERE id = ? LIMIT 1');
    $tStmt->execute([(int)$shipment['transporter_id']]);
    $t = $tStmt->fetch();
    if ($t) {
        notify_user((int)$t['user_id'], 'shipment_status', 'Shipment update', $msg, $shipmentId);
        emit_event((int)$t['user_id'], 'shipment.status', ['shipment_id'=>$shipmentId,'tracking_id'=>$trackingId,'status'=>$targetStatus], $shipmentId);
    }

    audit_log_action((int)$user['id'], 'shipment.status_updated', 'shipment', $shipmentId, ['from'=>$current,'to'=>$targetStatus,'tracking_id'=>$trackingId]);

    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    json_error('Status update failed. Please try again.', 500);
}

json_response(['ok' => true, 'message' => 'Status updated.', 'status' => $targetStatus]);
