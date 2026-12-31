<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers.php';
require_once __DIR__ . '/../workflow.php';

require_method('POST');
$user = require_role('transporter');
$transporter = require_approved_transporter($user);
$body = get_json_body();
require_csrf($body);

$shipmentId = int_field($body['shipment_id'] ?? 0, 0);
$action = str_field($body['action'] ?? '', 30);
$driverId = int_field($body['driver_id'] ?? 0, 0);
$note = str_field($body['note'] ?? '', 255);

if ($shipmentId <= 0) json_error('Shipment ID is required.', 422);
if (!in_array($action, ['accept', 'reject', 'assign'], true)) json_error('Invalid action.', 422);

$pdo = db();

$pdo->beginTransaction();
try {
    $stmt = $pdo->prepare("SELECT s.*, v.name AS vehicle_name
        FROM shipments s
        LEFT JOIN vehicles v ON v.id = s.vehicle_id
        WHERE s.id = ? AND s.transporter_id = ?
        FOR UPDATE");
    $stmt->execute([$shipmentId, (int)$transporter['id']]);
    $shipment = $stmt->fetch();
    if (!$shipment) {
        $pdo->rollBack();
        json_error('Shipment not found.', 404);
    }

    $current = $shipment['status'];

    if ($action === 'accept') {
        if ($current !== 'REQUESTED') {
            $pdo->rollBack();
            json_error('Only requested shipments can be accepted.', 409);
        }
        // Ensure vehicle not on another active trip (lock vehicle row to prevent race)
        if (!empty($shipment['vehicle_id'])) {
            $lockV = $pdo->prepare('SELECT id FROM vehicles WHERE id = ? FOR UPDATE');
            $lockV->execute([(int)$shipment['vehicle_id']]);
            $vStmt = $pdo->prepare("SELECT id FROM shipments WHERE vehicle_id = ? AND status IN ('ACCEPTED','ASSIGNED','PICKED_UP','IN_TRANSIT','OUT_FOR_DELIVERY') AND id <> ? LIMIT 1");
            $vStmt->execute([(int)$shipment['vehicle_id'], $shipmentId]);
            if ($vStmt->fetch()) {
                $pdo->rollBack();
                json_error('This vehicle is already on another active trip.', 409);
            }
        }

        $upd = $pdo->prepare("UPDATE shipments SET status='ACCEPTED', accepted_at = NOW() WHERE id = ? AND transporter_id = ? AND status = 'REQUESTED'");
        $upd->execute([$shipmentId, (int)$transporter['id']]);
        if ($upd->rowCount() !== 1) {
            $pdo->rollBack();
            json_error('Shipment could not be accepted (it may have changed).', 409);
        }
        $newStatus = 'ACCEPTED';
        $logNote = $note ?: 'Accepted by transporter';
    } elseif ($action === 'reject') {
        if ($current !== 'REQUESTED') {
            $pdo->rollBack();
            json_error('Only requested shipments can be rejected.', 409);
        }
        $upd = $pdo->prepare("UPDATE shipments SET status='REJECTED' WHERE id = ? AND transporter_id = ? AND status = 'REQUESTED'");
        $upd->execute([$shipmentId, (int)$transporter['id']]);
        if ($upd->rowCount() !== 1) {
            $pdo->rollBack();
            json_error('Shipment could not be rejected (it may have changed).', 409);
        }
        $newStatus = 'REJECTED';
        $logNote = $note ?: 'Rejected by transporter';
    } else { // assign
        if ($current !== 'ACCEPTED') {
            $pdo->rollBack();
            json_error('Only accepted shipments can be assigned.', 409);
        }
        if ($driverId <= 0) {
            $pdo->rollBack();
            json_error('Driver is required for assignment.', 422);
        }
        // Driver must belong to this transporter
        $dStmt = $pdo->prepare("SELECT d.id, d.user_id, u.name, u.status
            FROM drivers d JOIN users u ON u.id = d.user_id
            WHERE d.id = ? AND d.transporter_id = ? LIMIT 1 FOR UPDATE");
        $dStmt->execute([$driverId, (int)$transporter['id']]);
        $driver = $dStmt->fetch();
        if (!$driver || $driver['status'] !== 'active') {
            $pdo->rollBack();
            json_error('Invalid driver.', 422);
        }
        // Driver not on another active trip
        $activeStmt = $pdo->prepare("SELECT id FROM shipments WHERE driver_id = ? AND status IN ('ASSIGNED','PICKED_UP','IN_TRANSIT','OUT_FOR_DELIVERY') AND id <> ? LIMIT 1 FOR UPDATE");
        $activeStmt->execute([$driverId, $shipmentId]);
        if ($activeStmt->fetch()) {
            $pdo->rollBack();
            json_error('Driver is already on another active trip.', 409);
        }

        $upd = $pdo->prepare("UPDATE shipments SET status='ASSIGNED', driver_id = ?, assigned_at = NOW() WHERE id = ? AND transporter_id = ? AND status = 'ACCEPTED'");
        $upd->execute([$driverId, $shipmentId, (int)$transporter['id']]);
        if ($upd->rowCount() !== 1) {
            $pdo->rollBack();
            json_error('Shipment could not be assigned (it may have changed).', 409);
        }
        $newStatus = 'ASSIGNED';
        $logNote = $note ?: ('Driver ' . $driver['name'] . ' assigned');
    }

    // Tracking log
    $track = $pdo->prepare('INSERT INTO tracking (shipment_id, status, note, lat, lng, actor_user_id) VALUES (?, ?, ?, ?, ?, ?)');
    $track->execute([$shipmentId, $newStatus, $logNote, $shipment['pickup_lat'], $shipment['pickup_lng'], (int)$user['id']]);

    // Notifications
    $trackingId = $shipment['tracking_id'];
    $customerMsg = "Shipment {$trackingId} is now {$newStatus}.";
    notify_user((int)$shipment['customer_id'], 'shipment_status', 'Shipment update', $customerMsg, $shipmentId);
    emit_event((int)$shipment['customer_id'], 'shipment.status', ['shipment_id' => $shipmentId, 'tracking_id' => $trackingId, 'status' => $newStatus], $shipmentId);

    // Notify driver on assignment
    if ($action === 'assign' && !empty($driver['user_id'])) {
        notify_user((int)$driver['user_id'], 'shipment_assigned', 'New trip assigned', "You have been assigned to shipment {$trackingId}.", $shipmentId);
        emit_event((int)$driver['user_id'], 'shipment.assigned', ['shipment_id' => $shipmentId, 'tracking_id' => $trackingId, 'status' => $newStatus], $shipmentId);
    }

    // Notify transporter user too? (not necessary) but keep audit
    audit_log_action((int)$user['id'], "shipment.$action", 'shipment', $shipmentId, ['tracking_id' => $trackingId, 'status' => $newStatus]);

    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    json_error('Action failed. Please try again.', 500);
}

json_response(['ok' => true, 'message' => "Shipment {$action} successful.", 'status' => $newStatus]);
