<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/data.php';
require_once __DIR__ . '/includes/mailer.php';
require_login();

$user = current_user();
ensure_veterinarian_availability_column();
ensure_appointment_veterinarian_column();
$veterinarians = db()->query("SELECT id, name, is_available_for_booking FROM users WHERE role IN ('veterinarian', 'owner') ORDER BY name ASC")->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_clinical_notes'])) {
    $appointmentId = (int) ($_POST['appointment_id'] ?? 0);
    $returnView = in_array($_POST['return_view'] ?? '', ['history', 'archived'], true) ? $_POST['return_view'] : '';
    $redirectTo = 'appointments.php' . ($returnView !== '' ? '?view=' . rawurlencode($returnView) : '');
    if (!is_veterinarian_role($user['role'])) {
        flash('error', 'Only a veterinarian can save clinical visit notes.');
        redirect($redirectTo);
    }

    $appointmentStmt = db()->prepare('SELECT status, veterinarian_id FROM appointments WHERE id = ? LIMIT 1');
    $appointmentStmt->execute([$appointmentId]);
    $clinicalAppointment = $appointmentStmt->fetch();
    if (!$clinicalAppointment || !in_array($clinicalAppointment['status'], ['Checked In', 'Completed'], true)) {
        flash('error', 'Clinical notes can be added after the appointment is checked in.');
        redirect($redirectTo);
    }
    if ($clinicalAppointment['veterinarian_id'] !== null && (int) $clinicalAppointment['veterinarian_id'] !== (int) $user['id']) {
        flash('error', 'Only the veterinarian assigned to this appointment can save its clinical notes.');
        redirect($redirectTo);
    }

    $diagnosis = trim((string) ($_POST['diagnosis'] ?? ''));
    $prescription = trim((string) ($_POST['prescription'] ?? ''));
    $medicalInfo = trim((string) ($_POST['medical_info'] ?? ''));
    if ($diagnosis === '' && $prescription === '' && $medicalInfo === '') {
        flash('error', 'Add at least one clinical result before saving.');
        redirect($redirectTo);
    }

    ensure_appointment_clinical_notes_table();
    if ($clinicalAppointment['veterinarian_id'] === null) {
        $claimStmt = db()->prepare('UPDATE appointments SET veterinarian_id = ? WHERE id = ? AND veterinarian_id IS NULL');
        $claimStmt->execute([(int) $user['id'], $appointmentId]);
        if ($claimStmt->rowCount() === 0) {
            $assignedStmt = db()->prepare('SELECT veterinarian_id FROM appointments WHERE id = ?');
            $assignedStmt->execute([$appointmentId]);
            if ((int) $assignedStmt->fetchColumn() !== (int) $user['id']) {
                flash('error', 'Another veterinarian has taken responsibility for this appointment.');
                redirect($redirectTo);
            }
        }
    }
    $clinicalStmt = db()->prepare(
        'INSERT INTO appointment_clinical_notes (appointment_id, veterinarian_id, diagnosis, prescription, medical_info)
         VALUES (?, ?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE veterinarian_id = VALUES(veterinarian_id), diagnosis = VALUES(diagnosis),
            prescription = VALUES(prescription), medical_info = VALUES(medical_info)'
    );
    $clinicalStmt->execute([
        $appointmentId,
        (int) $user['id'],
        $diagnosis ?: null,
        $prescription ?: null,
        $medicalInfo ?: null,
    ]);
    flash('success', 'Clinical visit notes saved to the medical record.');
    redirect($redirectTo);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_appointment_product'])) {
    $appointmentId = (int) ($_POST['appointment_id'] ?? 0);
    $itemId = (int) ($_POST['item_id'] ?? 0);
    $quantity = filter_var($_POST['quantity'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $returnView = in_array($_POST['return_view'] ?? '', ['history', 'archived'], true) ? $_POST['return_view'] : '';
    $redirectTo = 'appointments.php' . ($returnView !== '' ? '?view=' . rawurlencode($returnView) : '');
    if (!is_veterinarian_role($user['role'])) {
        flash('error', 'Only the veterinarian assigned to the appointment can record additional products.');
        redirect($redirectTo);
    }
    if ($appointmentId < 1 || $itemId < 1 || $quantity === false) {
        flash('error', 'Choose a product and enter a quantity greater than zero.');
        redirect($redirectTo);
    }

    ensure_appointment_additional_products_table();
    ensure_inventory_archived_column();
    $pdo = db();
    try {
        $pdo->beginTransaction();
        $appointmentStmt = $pdo->prepare('SELECT status, veterinarian_id FROM appointments WHERE id = ? FOR UPDATE');
        $appointmentStmt->execute([$appointmentId]);
        $appointment = $appointmentStmt->fetch();
        if (!$appointment || $appointment['status'] !== 'Checked In') {
            throw new RuntimeException('Additional products can be recorded while the appointment is checked in, before it is completed.');
        }
        if ($appointment['veterinarian_id'] !== null && (int) $appointment['veterinarian_id'] !== (int) $user['id']) {
            throw new RuntimeException('Only the veterinarian assigned to this appointment can record additional products.');
        }
        if ($appointment['veterinarian_id'] === null) {
            $pdo->prepare('UPDATE appointments SET veterinarian_id = ? WHERE id = ? AND veterinarian_id IS NULL')
                ->execute([(int) $user['id'], $appointmentId]);
        }

        $itemStmt = $pdo->prepare('SELECT id, item_name, unit, is_archived FROM inventory_items WHERE id = ? FOR UPDATE');
        $itemStmt->execute([$itemId]);
        $item = $itemStmt->fetch();
        if (!$item || (int) $item['is_archived'] === 1) {
            throw new RuntimeException('That product is no longer available in inventory.');
        }
        $pdo->prepare('INSERT INTO appointment_additional_products (appointment_id, item_id, quantity, veterinarian_id, is_deducted) VALUES (?, ?, ?, ?, 0)')
            ->execute([$appointmentId, $itemId, $quantity, (int) $user['id']]);
        $pdo->commit();
        flash('success', sprintf('%d %s of %s added to the visit record. Stock will be deducted when the appointment is completed.', $quantity, $item['unit'], $item['item_name']));
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        if ($error instanceof PDOException) error_log('Additional appointment product could not be saved: ' . $error->getMessage());
        flash('error', $error instanceof RuntimeException && !($error instanceof PDOException)
            ? $error->getMessage()
            : 'The additional product could not be recorded. Inventory was not changed.');
    }
    redirect($redirectTo);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['remove_appointment_product'])) {
    $productUsageId = (int) ($_POST['product_usage_id'] ?? 0);
    $returnView = in_array($_POST['return_view'] ?? '', ['history', 'archived'], true) ? $_POST['return_view'] : '';
    $redirectTo = 'appointments.php' . ($returnView !== '' ? '?view=' . rawurlencode($returnView) : '');
    if (!is_veterinarian_role($user['role'])) {
        flash('error', 'Only a veterinarian can edit additional products for an appointment.');
        redirect($redirectTo);
    }
    ensure_appointment_additional_products_table();
    $removeStmt = db()->prepare(
        "DELETE ap FROM appointment_additional_products ap
         JOIN appointments a ON a.id = ap.appointment_id
         WHERE ap.id = ? AND ap.is_deducted = 0 AND a.status = 'Checked In'
           AND a.veterinarian_id = ? AND ap.veterinarian_id = ?"
    );
    $removeStmt->execute([$productUsageId, (int) $user['id'], (int) $user['id']]);
    flash($removeStmt->rowCount() ? 'success' : 'error', $removeStmt->rowCount() ? 'Additional product removed from the visit.' : 'That product can no longer be removed.');
    redirect($redirectTo);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['archive_appointment']) && in_array($user['role'], ['admin', 'owner', 'veterinarian', 'staff'], true)) {
    ensure_appointment_archived_column();
    $appointmentId = (int) $_POST['archive_appointment'];
    $assignedVetStmt = db()->prepare('SELECT veterinarian_id FROM appointments WHERE id = ?');
    $assignedVetStmt->execute([$appointmentId]);
    $assignedVetId = $assignedVetStmt->fetchColumn();
    if ($assignedVetId !== false && $assignedVetId !== null
        && (!is_veterinarian_role($user['role']) || (int) $assignedVetId !== (int) $user['id'])) {
        flash('error', 'Only the assigned veterinarian can archive this appointment.');
        redirect('appointments.php?view=history');
    }
    $stmt = db()->prepare('UPDATE appointments SET is_archived = 1 WHERE id = ?');
    $stmt->execute([$appointmentId]);
    if ($stmt->rowCount()) {
        create_notification((int) $user['id'], 'appointment_archived', 'Appointment archived', 'You archived an appointment from booking history.');
    }
    flash($stmt->rowCount() ? 'success' : 'error', $stmt->rowCount() ? 'Appointment archived.' : 'Appointment could not be archived.');
    redirect('appointments.php?view=history');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['restore_appointment']) && in_array($user['role'], ['admin', 'owner', 'veterinarian', 'staff'], true)) {
    ensure_appointment_archived_column();
    $appointmentId = (int) $_POST['restore_appointment'];
    $assignedVetStmt = db()->prepare('SELECT veterinarian_id FROM appointments WHERE id = ?');
    $assignedVetStmt->execute([$appointmentId]);
    $assignedVetId = $assignedVetStmt->fetchColumn();
    if ($assignedVetId !== false && $assignedVetId !== null
        && (!is_veterinarian_role($user['role']) || (int) $assignedVetId !== (int) $user['id'])) {
        flash('error', 'Only the assigned veterinarian can restore this appointment.');
        redirect('appointments.php?view=archived');
    }
    $stmt = db()->prepare('UPDATE appointments SET is_archived = 0 WHERE id = ?');
    $stmt->execute([$appointmentId]);
    flash($stmt->rowCount() ? 'success' : 'error', $stmt->rowCount() ? 'Appointment restored.' : 'Appointment could not be restored.');
    redirect('appointments.php?view=archived');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['appointment_id'])) {
    $appointmentId = (int) $_POST['appointment_id'];

    // Client cancellation
    if ($user['role'] === 'client' && ($_POST['action'] ?? '') === 'cancel') {
        $stmt = db()->prepare('SELECT * FROM appointments WHERE id = ? AND user_id = ? LIMIT 1');
        $stmt->execute([$appointmentId, (int) $user['id']]);
        $appt = $stmt->fetch();

        if ($appt && in_array($appt['status'], ['Pending', 'Approved'], true)) {
            ensure_cancellation_reason_column();
            $reason = trim($_POST['cancel_reason'] ?? '');
            db()->prepare('UPDATE appointments SET status = ?, cancellation_reason = ? WHERE id = ?')
                 ->execute(['Cancelled', $reason ?: null, $appointmentId]);
            create_notification(
                (int) $user['id'],
                'appointment_cancelled',
                'Appointment cancelled',
                'You cancelled your ' . $appt['service_name'] . ' appointment on ' . $appt['appointment_date'] . ($reason ? '. Reason: ' . $reason : '.')
            );
            $cancellationMessage = $user['name'] . ' cancelled their ' . $appt['service_name'] . ' appointment on ' . $appt['appointment_date'] . ($reason ? '. Reason: ' . $reason : '') . '.';
            if (!empty($appt['veterinarian_id'])) {
                create_notification((int) $appt['veterinarian_id'], 'appointment_cancelled', 'Appointment cancelled', $cancellationMessage);
            } else {
                notify_staff('appointment_cancelled', 'Appointment cancelled', $cancellationMessage);
            }
            flash('success', 'Your appointment has been cancelled.');
        } else {
            flash('error', 'This appointment cannot be cancelled.');
        }
        redirect('appointments.php');
    }

    // Staff status update
    if (isset($_POST['status']) && in_array($user['role'], ['admin', 'owner', 'veterinarian', 'staff'], true)) {
        $status = trim($_POST['status']);
        $rejectionReason = trim($_POST['rejection_reason'] ?? '');
        ensure_appointment_pets_table();
        $prevStmt = db()->prepare(
            'SELECT status, service_key, appointment_date, appointment_time, veterinarian_id,
                    COALESCE(NULLIF((SELECT COUNT(*) FROM appointment_pets ap WHERE ap.appointment_id = appointments.id), 0), 1) AS pet_count
             FROM appointments WHERE id = ?'
        );
        $prevStmt->execute([$appointmentId]);
        $prev = $prevStmt->fetch();
        $allowedTransitions = [
            'Pending'   => ['Approved', 'Rejected'],
            'Approved'  => ['Checked In', 'Completed'],
            'Checked In'=> ['Completed'],
        ];
        $validTransition = $prev && in_array($status, $allowedTransitions[$prev['status']] ?? [], true);
        $isDifferentVeterinarian = $prev
            && $prev['veterinarian_id'] !== null
            && (!is_veterinarian_role($user['role']) || (int) $prev['veterinarian_id'] !== (int) $user['id']);
        $approvalVeterinarianId = $prev && $prev['veterinarian_id'] !== null
            ? (int) $prev['veterinarian_id']
            : (is_veterinarian_role($user['role']) ? (int) $user['id'] : null);
        $requiresVeterinarianApprover = $status === 'Approved'
            && $prev
            && $prev['veterinarian_id'] === null
            && !is_veterinarian_role($user['role']);
        $approvalConflict = $status === 'Approved' && $prev && $approvalVeterinarianId !== null && appointment_time_conflicts(
            (string) $prev['appointment_date'],
            substr((string) $prev['appointment_time'], 0, 5),
            (string) $prev['service_key'],
            (int) $prev['pet_count'],
            $approvalVeterinarianId
        );

        if ($validTransition && !$isDifferentVeterinarian && !$requiresVeterinarianApprover && !$approvalConflict && ($status !== 'Rejected' || $rejectionReason !== '')) {
            ensure_appointment_deducted_column();
            if ($status === 'Rejected') ensure_rejection_reason_column();
            if ($status === 'Completed') {
                ensure_appointment_additional_products_table();
                ensure_service_supplies_table();
            }

            $pdo = db();
            try {
                $pdo->beginTransaction();
                $lockedStmt = $pdo->prepare('SELECT status, service_key, veterinarian_id FROM appointments WHERE id = ? FOR UPDATE');
                $lockedStmt->execute([$appointmentId]);
                $lockedAppointment = $lockedStmt->fetch();
                if (!$lockedAppointment || $lockedAppointment['status'] !== $prev['status']) {
                    throw new RuntimeException('This appointment changed. Refresh the page and try again.');
                }
                if ($lockedAppointment['veterinarian_id'] !== null
                    && (!is_veterinarian_role($user['role']) || (int) $lockedAppointment['veterinarian_id'] !== (int) $user['id'])) {
                    throw new RuntimeException('Only the assigned veterinarian can update this appointment.');
                }

                if ($status === 'Completed') {
                    deduct_appointment_additional_products($appointmentId);
                }

                if ($status === 'Rejected') {
                    $pdo->prepare('UPDATE appointments SET status = ?, rejection_reason = ? WHERE id = ?')
                        ->execute([$status, $rejectionReason, $appointmentId]);
                } elseif ($status === 'Approved' && $lockedAppointment['veterinarian_id'] === null && is_veterinarian_role($user['role'])) {
                    $pdo->prepare('UPDATE appointments SET status = ?, veterinarian_id = ? WHERE id = ?')
                        ->execute([$status, (int) $user['id'], $appointmentId]);
                } else {
                    $pdo->prepare('UPDATE appointments SET status = ? WHERE id = ?')->execute([$status, $appointmentId]);
                }

                if ($prev && $prev['status'] !== $status) {
                    if ($status === 'Completed' && $prev['status'] !== 'Completed') {
                        deduct_service_supplies($appointmentId, $lockedAppointment['service_key']);
                    } elseif ($status !== 'Completed' && $prev['status'] === 'Completed') {
                        restore_service_supplies($appointmentId, $lockedAppointment['service_key']);
                    }
                }
                $pdo->commit();
            } catch (Throwable $error) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                if ($error instanceof PDOException) error_log('Appointment status transaction failed: ' . $error->getMessage());
                flash('error', $error instanceof RuntimeException && !($error instanceof PDOException)
                    ? $error->getMessage()
                    : 'The appointment could not be updated. Inventory was not changed.');
                redirect('appointments.php');
            }

            if ($prev && $prev['status'] !== $status) {
                create_notification(
                    (int) $user['id'],
                    'appointment_status_changed',
                    'Appointment status changed',
                    'You changed an appointment status from ' . $prev['status'] . ' to ' . $status . '.'
                );
            }

            $query = db()->prepare(
                'SELECT a.user_id, u.name AS client_name, u.email AS client_email, v.name AS veterinarian_name,
                        a.service_name, a.appointment_date, a.appointment_time
                 FROM appointments a
                 JOIN users u ON u.id = a.user_id
                 LEFT JOIN users v ON v.id = a.veterinarian_id
                 WHERE a.id = ?'
            );
            $query->execute([$appointmentId]);
            $row = $query->fetch();
            if ($row) {
                create_notification(
                    (int) $row['user_id'],
                    'status_updated',
                    $status === 'Rejected' ? 'Appointment Rejected' : 'Appointment status updated',
                    $status === 'Rejected'
                        ? 'Your ' . $row['service_name'] . ' appointment on ' . $row['appointment_date'] . ' was rejected. Reason: ' . $rejectionReason
                        : 'Your ' . $row['service_name'] . ' appointment on ' . $row['appointment_date'] . ' is now marked as ' . $status . '.'
                );

                if (in_array($status, ['Approved', 'Rejected'], true)) {
                    $emailSent = send_appointment_status_email(
                        (string) $row['client_email'],
                        (string) $row['client_name'],
                        $status,
                        (string) $row['service_name'],
                        (string) $row['appointment_date'],
                        (string) $row['appointment_time'],
                        $status === 'Rejected' ? $rejectionReason : '',
                        (string) ($row['veterinarian_name'] ?? '')
                    );
                    if (!$emailSent) {
                        error_log('Appointment status email could not be sent for appointment ' . $appointmentId . '.');
                    }
                } else {
                    $emailSent = true;
                }
            } else {
                $emailSent = true;
            }

            flash(
                $emailSent ? 'success' : 'error',
                $emailSent
                    ? 'Appointment status updated.'
                    : 'Appointment status updated, but the customer email could not be sent.'
            );
            redirect('appointments.php');
        } elseif ($isDifferentVeterinarian) {
            flash('error', 'Only the veterinarian assigned to this appointment can update it.');
            redirect('appointments.php');
        } elseif ($requiresVeterinarianApprover) {
            flash('error', 'A veterinarian must approve an appointment with no preferred veterinarian.');
            redirect('appointments.php');
        } elseif ($approvalConflict) {
            flash('error', 'That veterinarian or service now has an overlapping appointment. Please choose another time or veterinarian before approval.');
            redirect('appointments.php');
        } elseif ($status === 'Rejected' && $rejectionReason === '') {
            flash('error', 'Please provide a reason for rejecting this appointment.');
            redirect('appointments.php');
        } else {
            flash('error', 'That status change is not available for this appointment.');
            redirect('appointments.php');
        }
    }
}

// Staff/Owner walk-in appointment
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['walkin_appointment']) && in_array($user['role'], ['admin', 'owner', 'veterinarian', 'staff'], true)) {
    ensure_appointment_medical_history_column();
    ensure_appointment_veterinarian_column();
    ensure_veterinarian_availability_column();
    $allServices   = services();
    $serviceKeysRaw = $_POST['walkin_service_keys'] ?? [];
    $petNamesRaw = $_POST['walkin_pet_names'] ?? [];
    $petIdsRaw = $_POST['walkin_pet_ids'] ?? [];
    $petTypesRaw = $_POST['walkin_pet_types'] ?? [];
    $petTypeOthersRaw = $_POST['walkin_pet_type_others'] ?? [];
    $petBreedsRaw = $_POST['walkin_pet_breeds'] ?? [];
    $petBreedOthersRaw = $_POST['walkin_pet_breed_others'] ?? [];
    $walkinRows = [];
    $invalidWalkinRows = !is_array($serviceKeysRaw) || !is_array($petNamesRaw) || !is_array($petIdsRaw)
        || !is_array($petTypesRaw) || !is_array($petTypeOthersRaw) || !is_array($petBreedsRaw) || !is_array($petBreedOthersRaw)
        || count($serviceKeysRaw) < 1 || count($serviceKeysRaw) > 3 || count($serviceKeysRaw) !== count($petNamesRaw);
    if (!$invalidWalkinRows) {
        foreach ($serviceKeysRaw as $i => $rawServiceKey) {
            $rowServiceKey = trim((string) $rawServiceKey);
            $petName = trim((string) ($petNamesRaw[$i] ?? ''));
            $petType = trim((string) ($petTypesRaw[$i] ?? ''));
            $petBreed = trim((string) ($petBreedsRaw[$i] ?? ''));
            if ($petType === 'Other') $petType = trim((string) ($petTypeOthersRaw[$i] ?? ''));
            if ($petBreed === 'Other') $petBreed = trim((string) ($petBreedOthersRaw[$i] ?? ''));
            if (!isset($allServices[$rowServiceKey]) || $petName === '' || mb_strlen($petName) > 30) {
                $invalidWalkinRows = true;
                continue;
            }
            $walkinRows[] = ['service_key' => $rowServiceKey, 'pet_name' => $petName,
                'pet_id' => (int) ($petIdsRaw[$i] ?? 0), 'pet_type' => $petType, 'pet_breed' => $petBreed];
        }
    }
    $veterinarianIdRaw = trim((string) ($_POST['veterinarian_id'] ?? ''));
    $veterinarianId = null;
    $invalidVeterinarian = false;
    $unavailableVeterinarian = false;
    if ($veterinarianIdRaw !== '') {
        $parsedVeterinarianId = filter_var($veterinarianIdRaw, FILTER_VALIDATE_INT);
        if ($parsedVeterinarianId === false || $parsedVeterinarianId < 1) {
            $invalidVeterinarian = true;
        } else {
            $vetStmt = db()->prepare("SELECT id, is_available_for_booking FROM users WHERE id = ? AND role IN ('veterinarian', 'owner') LIMIT 1");
            $vetStmt->execute([(int) $parsedVeterinarianId]);
            $selectedVet = $vetStmt->fetch();
            $veterinarianId = $selectedVet ? (int) $parsedVeterinarianId : null;
            $invalidVeterinarian = $veterinarianId === null;
            $unavailableVeterinarian = $selectedVet && !(bool) $selectedVet['is_available_for_booking'];
        }
    }
    $clientId      = (int) ($_POST['client_id'] ?? 0);
    $clientNameRaw  = trim($_POST['client_name_input'] ?? '');
    $clientEmailRaw = trim($_POST['client_email'] ?? '');
    $clientPhoneRaw = trim($_POST['client_phone'] ?? '');
    $date          = is_string($_POST['appointment_date'] ?? null) ? $_POST['appointment_date'] : '';
    $time          = is_string($_POST['appointment_time'] ?? null) ? $_POST['appointment_time'] : '';
    $notes         = trim($_POST['notes'] ?? '');
    $walkinPassword = null;

    // Validate the submitted date/time before creating or changing client/pet records.
    if (!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $time) || $time < '08:00' || $time > '16:00') {
        flash('error', 'Choose a walk-in time between 8:00 AM and 4:00 PM.');
        redirect('appointments.php');
    }

    if ($clientEmailRaw === '' || !filter_var($clientEmailRaw, FILTER_VALIDATE_EMAIL)) {
        flash('error', 'Enter a valid email address.');
        redirect('appointments.php');
    }
    if (!str_ends_with(strtolower($clientEmailRaw), '@gmail.com')) {
        flash('error', 'Enter a valid Gmail address.');
        redirect('appointments.php');
    }
    if ($clientPhoneRaw !== '' && !is_valid_mobile_phone($clientPhoneRaw)) {
        flash('error', 'Enter a valid mobile number starting with 09 and containing 11 digits.');
        redirect('appointments.php');
    }

    $emailClientStmt = db()->prepare('SELECT id, name FROM users WHERE LOWER(email) = LOWER(?) AND role = "client" LIMIT 1');
    $emailClientStmt->execute([$clientEmailRaw]);
    $emailClient = $emailClientStmt->fetch();
    if ($emailClient && $clientId && $clientId !== (int) $emailClient['id']) {
        flash('error', 'The email address must match the selected client.');
        redirect('appointments.php');
    }
    if ($emailClient) {
        $clientId = (int) $emailClient['id'];
        $clientNameRaw = (string) $emailClient['name'];
    } else {
        $emailUsedStmt = db()->prepare('SELECT 1 FROM users WHERE LOWER(email) = LOWER(?) LIMIT 1');
        $emailUsedStmt->execute([$clientEmailRaw]);
        if ($emailUsedStmt->fetchColumn()) {
            flash('error', 'That email address is already used by a non-client account.');
            redirect('appointments.php');
        }
        if ($clientId > 0) {
            flash('error', 'The email address must match the selected client.');
            redirect('appointments.php');
        }
        if ($clientNameRaw === '') {
            flash('error', 'Enter the client name to create a new client account.');
            redirect('appointments.php');
        }
    }
    if (mb_strlen($clientNameRaw) > 30 || $invalidWalkinRows || $invalidVeterinarian || $unavailableVeterinarian) {
        $message = $unavailableVeterinarian
            ? 'That veterinarian is currently out. Please choose someone else or select no preference.'
            : 'Enter a client name up to 30 characters and add 1 to 3 valid pet and service rows.';
        flash('error', $message);
        redirect('appointments.php');
    }

    // Create a client account for a valid email that is not registered yet.
    if (!$clientId && $clientNameRaw !== '') {
        $walkinPassword = bin2hex(random_bytes(8));
        $guestPwd = password_hash($walkinPassword, PASSWORD_DEFAULT);
        db()->prepare('INSERT INTO users (name, email, phone, password_hash, role) VALUES (?, ?, ?, ?, "client")')
           ->execute([$clientNameRaw, $clientEmailRaw, $clientPhoneRaw, $guestPwd]);
        $clientId = (int) db()->lastInsertId();
        if (!send_walkin_credentials_email($clientEmailRaw, $clientNameRaw, $walkinPassword)) {
            error_log('Could not send walk-in account credentials to ' . $clientEmailRaw);
            flash('error', 'The walk-in account was created, but its password email could not be sent. Ask the client to use Forgot Password.');
        }
    }
    if ($clientId && $clientPhoneRaw !== '') {
        db()->prepare('UPDATE users SET phone = ? WHERE id = ? AND role = "client"')->execute([$clientPhoneRaw, $clientId]);
    }

    if ($date === '' || $time === '' || !$clientId) {
        flash('error', 'Please fill in all required fields.');
    } elseif (date('w', strtotime($date)) === '0') {
        flash('error', 'The clinic is closed on Sundays. Please choose another date.');
    } elseif (array_reduce($walkinRows, static fn(bool $bad, array $row): bool => $bad || appointment_time_unavailable($date, $time, $row['service_key']), false)) {
        flash('error', 'Choose a time that lets every service finish before the clinic closes and has not passed.');
    } elseif (array_reduce($walkinRows, static fn(bool $conflict, array $row): bool => $conflict || appointment_time_conflicts($date, $time, $row['service_key'], 1, is_grooming_service($row['service_key']) ? null : $veterinarianId), false)) {
        flash('error', 'That veterinarian or service overlaps another appointment. Choose a different time or veterinarian.');
    } elseif (array_reduce($walkinRows, static fn(bool $tooLate, array $row): bool => $tooLate || strtotime($date . ' ' . $time) + service_duration_minutes($row['service_key']) * 60 > strtotime($date . ' 18:00'), false)) {
        flash('error', 'The selected services run past closing time. Choose an earlier time or fewer services.');
    } else {
        ensure_walkin_column();
        ensure_pet_breed_column();
        $stmt = db()->prepare('INSERT INTO appointments (user_id, pet_id, service_key, service_name, appointment_date, appointment_time, notes, status, medical_history_path, is_walkin, veterinarian_id) VALUES (?, ?, ?, ?, ?, ?, ?, "Checked In", NULL, 1, ?)');
        foreach ($walkinRows as $row) {
            $petId = $row['pet_id'];
            if ($petId > 0) {
                $ownedPetStmt = db()->prepare('SELECT id FROM pets WHERE id = ? AND user_id = ? LIMIT 1');
                $ownedPetStmt->execute([$petId, $clientId]);
                if (!$ownedPetStmt->fetchColumn()) $petId = 0;
            }
            if (!$petId) {
                $findPetStmt = db()->prepare('SELECT id FROM pets WHERE LOWER(name) = LOWER(?) AND user_id = ? LIMIT 1');
                $findPetStmt->execute([$row['pet_name'], $clientId]);
                $petId = (int) ($findPetStmt->fetchColumn() ?: 0);
            }
            if (!$petId) {
                db()->prepare('INSERT INTO pets (user_id, name, pet_type, breed) VALUES (?, ?, ?, ?)')
                    ->execute([$clientId, $row['pet_name'], $row['pet_type'] ?: 'Unknown', $row['pet_breed'] ?: null]);
                $petId = (int) db()->lastInsertId();
            } elseif ($row['pet_type'] !== '' || $row['pet_breed'] !== '') {
                db()->prepare('UPDATE pets SET pet_type = COALESCE(NULLIF(?, ""), pet_type), breed = COALESCE(NULLIF(?, ""), breed) WHERE id = ? AND user_id = ?')
                    ->execute([$row['pet_type'], $row['pet_breed'], $petId, $clientId]);
            }
            $service = $allServices[$row['service_key']];
            $rowVetId = is_grooming_service($row['service_key']) ? null : $veterinarianId;
            $stmt->execute([$clientId, $petId, $row['service_key'], $service['label'], $date, $time, $notes, $rowVetId]);
            create_notification($clientId, 'appointment_booked', 'Walk-in appointment added', sprintf('%s booked a walk-in %s appointment for %s at %s.', $user['name'], $service['label'], $date, substr($time, 0, 5)));
            if ($rowVetId !== null) {
                create_notification($rowVetId, 'appointment_booked', 'Walk-in appointment assigned to you', sprintf('%s booked a walk-in %s appointment for %s at %s.', $clientNameRaw, $service['label'], $date, substr($time, 0, 5)));
            }
        }
        create_notification((int) $user['id'], 'walkin_created', 'Walk-in appointment created', sprintf('You created a %d-service walk-in for %s on %s at %s.', count($walkinRows), $clientNameRaw ?: 'a client', $date, substr($time, 0, 5)));
        flash('success', count($walkinRows) . ' walk-in service appointment(s) created successfully.');
    }
    redirect('appointments.php');
}

// Client new booking
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['book_appointment']) && $user['role'] === 'client') {
    ensure_appointment_medical_history_column();
    $allServices = services();
    $petIdsRaw = $_POST['booking_pet_ids'] ?? [];
    $serviceKeysRaw = $_POST['booking_service_keys'] ?? [];
    $bookingRows = [];
    $invalidBookingRows = !is_array($petIdsRaw) || !is_array($serviceKeysRaw)
        || count($petIdsRaw) < 1 || count($petIdsRaw) > 3 || count($petIdsRaw) !== count($serviceKeysRaw);
    if (!$invalidBookingRows) {
        foreach ($petIdsRaw as $index => $rawPetId) {
            $parsedPetId = filter_var($rawPetId, FILTER_VALIDATE_INT);
            $rowServiceKey = trim((string) ($serviceKeysRaw[$index] ?? ''));
            if ($parsedPetId === false || $parsedPetId < 1 || !isset($allServices[$rowServiceKey])) {
                $invalidBookingRows = true;
                continue;
            }
            $bookingRows[] = ['pet_id' => (int) $parsedPetId, 'service_key' => $rowServiceKey];
        }
    }
    $petIds = array_column($bookingRows, 'pet_id');
    $uniquePetIds = array_values(array_unique($petIds));
    $invalidPetId = false;
    $petCount = count($bookingRows);
    $date        = $_POST['appointment_date'] ?? '';
    $time        = $_POST['appointment_time'] ?? '';
    $veterinarianIdRaw = trim((string) ($_POST['veterinarian_id'] ?? ''));
    $veterinarianId = null;
    $invalidVeterinarian = false;
    $unavailableVeterinarian = false;
    if ($veterinarianIdRaw !== '') {
        $parsedVeterinarianId = filter_var($veterinarianIdRaw, FILTER_VALIDATE_INT);
        if ($parsedVeterinarianId === false || $parsedVeterinarianId < 1) {
            $invalidVeterinarian = true;
        } else {
            $vetStmt = db()->prepare("SELECT id, is_available_for_booking FROM users WHERE id = ? AND role IN ('veterinarian', 'owner') LIMIT 1");
            $vetStmt->execute([(int) $parsedVeterinarianId]);
            $selectedVet = $vetStmt->fetch();
            $veterinarianId = $selectedVet ? (int) $parsedVeterinarianId : null;
            $invalidVeterinarian = $veterinarianId === null;
            $unavailableVeterinarian = $selectedVet && !(bool) $selectedVet['is_available_for_booking'];
        }
    }
    $notes       = trim($_POST['notes'] ?? '');
    $phone       = trim($_POST['phone'] ?? (string) ($user['phone'] ?? ''));

    $selectedPetsOwned = false;
    if ($uniquePetIds) {
        $petPlaceholders = implode(',', array_fill(0, count($uniquePetIds), '?'));
        $ownedPetsStmt = db()->prepare('SELECT COUNT(*) FROM pets WHERE user_id = ? AND id IN (' . $petPlaceholders . ')');
        $ownedPetsStmt->execute(array_merge([(int) $user['id']], $uniquePetIds));
        $selectedPetsOwned = (int) $ownedPetsStmt->fetchColumn() === count($uniquePetIds);
    }

    if (!is_valid_mobile_phone($phone)) {
        flash('error', 'Enter a valid mobile number starting with 09 and containing 11 digits before booking.');
    } elseif ($date === '' || $time === '') {
        flash('error', 'Choose an available date and time from the calendar before booking services.');
    } elseif ($invalidBookingRows || $invalidPetId) {
        flash('error', 'Add between 1 and 3 rows, and choose a pet and service for each row.');
    } elseif (!$selectedPetsOwned) {
        flash('error', 'Please select pets from your account.');
    } elseif ($invalidVeterinarian) {
        flash('error', 'Please select a valid veterinarian.');
    } elseif ($unavailableVeterinarian) {
        flash('error', 'That veterinarian is currently out. Please choose someone else or select no preference.');
    } elseif (appointment_time_unavailable($date, $time)) {
        flash('error', 'Choose a time between 8:00 AM and 4:00 PM when the full appointment fits before the clinic closes at 6:00 PM.');
    } elseif (date('w', strtotime($date)) === '0') {
        flash('error', 'The clinic is closed on Sundays. Please choose another date.');
    } elseif (array_sum(array_map(static fn(array $row): int => service_duration_minutes($row['service_key']), $bookingRows)) > 0
        && strtotime($date . ' ' . $time) + array_sum(array_map(static fn(array $row): int => service_duration_minutes($row['service_key']), $bookingRows)) * 60 > strtotime($date . ' 18:00')) {
        flash('error', 'The combined services will run past the clinic closing time. Choose an earlier time or fewer services.');
    } elseif (array_reduce($bookingRows, static function (bool $hasConflict, array $row) use ($date, $time, $veterinarianId): bool {
        return $hasConflict || appointment_time_conflicts($date, $time, $row['service_key'], 1, is_grooming_service($row['service_key']) ? null : $veterinarianId);
    }, false)) {
        flash('error', 'That veterinarian or service is already booked at that time. Please choose another time or veterinarian.');
    } else {
        $file = $_FILES['medical_history'] ?? null;

        $medHistoryPath = null;

        if ($file && $file['error'] === UPLOAD_ERR_OK) {
            $allowed = ['pdf' => 'application/pdf', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png'];
            $ext     = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
            if (!array_key_exists($ext, $allowed) || $file['size'] > 5 * 1024 * 1024) {
                flash('error', 'Medical history must be a PDF, JPG, or PNG under 5MB.');
                redirect('appointments.php');
            }
            $filename = uniqid('mh_', true) . '.' . $ext;
            $uploadDir = __DIR__ . '/uploads/medical-history';
            if (!is_dir($uploadDir) && !mkdir($uploadDir, 0755, true) && !is_dir($uploadDir)) {
                flash('error', 'Medical history could not be saved. Please try again.');
                redirect('appointments.php');
            }
            $dest = $uploadDir . '/' . $filename;
            if (!move_uploaded_file($file['tmp_name'], $dest)) {
                flash('error', 'Medical history could not be saved. Please try again.');
                redirect('appointments.php');
            }
            $medHistoryPath = 'uploads/medical-history/' . $filename;
        }

        save_booking_phone((int) $user['id'], $phone);
        $stmt = db()->prepare('INSERT INTO appointments (user_id, pet_id, service_key, service_name, appointment_date, appointment_time, notes, status, medical_history_path, veterinarian_id) VALUES (?, ?, ?, ?, ?, ?, ?, "Pending", ?, ?)');
        $bookedLabels = [];
        foreach ($bookingRows as $row) {
            $svc = $allServices[$row['service_key']];
            $rowVeterinarianId = is_grooming_service($row['service_key']) ? null : $veterinarianId;
            $stmt->execute([(int) $user['id'], $row['pet_id'], $row['service_key'], $svc['label'], $date, $time, $notes, $medHistoryPath, $rowVeterinarianId]);
            $bookedLabels[] = $svc['label'];
            $staffMessage = $user['name'] . ' booked ' . $svc['label'] . ' on ' . $date . ' at ' . substr($time, 0, 5) . '.';
            if ($rowVeterinarianId !== null) {
                create_notification($rowVeterinarianId, 'appointment_booked', 'Appointment assigned to you', $staffMessage);
            } else {
                notify_staff('appointment_booked', 'New appointment booked', $staffMessage);
            }
        }
        create_notification((int) $user['id'], 'appointment_booked', 'Appointments booked', sprintf('You booked %d service(s) for %s at %s.', count($bookingRows), $date, substr($time, 0, 5)));
        flash('success', count($bookingRows) . ' service appointment(s) booked successfully.');
        redirect('appointments.php');
    }
}

$viewArchived = ($_GET['view'] ?? '') === 'archived' && in_array($user['role'], ['admin', 'owner', 'veterinarian', 'staff'], true);
$viewHistory  = ($_GET['view'] ?? '') === 'history';
$appointments = $viewArchived
    ? archived_appointments($user['role'], (int) $user['id'])
    : ($viewHistory
        ? history_appointments($user['role'], (int) $user['id'])
        : upcoming_appointments($user['role'], (int) $user['id']));

$pets        = $user['role'] === 'client' ? user_pets((int) $user['id']) : [];
$allServices = services();

$walkinClients      = [];
$walkinPetsMap      = [];
$walkinAppointments = [];
if (in_array($user['role'], ['admin', 'owner', 'veterinarian', 'staff'], true)) {
    $walkinClients = all_clients();
    ensure_pet_breed_column();
    $petsStmt      = db()->query('SELECT id, user_id, name, pet_type, breed, age, age_unit FROM pets ORDER BY name ASC');
    foreach ($petsStmt->fetchAll() as $p) {
        $walkinPetsMap[(int) $p['user_id']][] = $p;
    }
    $walkinAppointments = walkin_appointments();
}

$clinicalNotesMap = is_veterinarian_role($user['role'])
    ? appointment_clinical_notes_for(array_merge(array_column($appointments, 'id'), array_column($walkinAppointments, 'id')))
    : [];
$appointmentProductsMap = is_veterinarian_role($user['role'])
    ? appointment_additional_products_for(array_merge(array_column($appointments, 'id'), array_column($walkinAppointments, 'id')))
    : [];
$additionalProductInventory = is_veterinarian_role($user['role'])
    ? array_values(array_filter(inventory_items(), static fn(array $item): bool => (int) $item['quantity'] > 0))
    : [];

$calAllBookings = !$viewHistory && !$viewArchived
    ? appointments_by_date(false, $user['role'], (int) $user['id'])
    : [];

$pageTitle  = $viewArchived ? 'Archived Appointments' : ($viewHistory ? 'History' : 'Appointments');
$activePage = $viewHistory || $viewArchived ? 'booked' : 'appointments';
$isStaffUpcoming = in_array($user['role'], ['admin', 'owner', 'veterinarian', 'staff'], true) && !$viewHistory && !$viewArchived;
require_once __DIR__ . '/includes/header.php';
?>
<section class="dashboard-grid">
    <?php require_once __DIR__ . '/includes/sidebar.php'; ?>
    <div class="<?= $isStaffUpcoming ? 'appointments-page-main' : '' ?>">
    <?php if ($isStaffUpcoming): ?>
        <div class="appt-split-grid">
    <?php endif; ?>
    <section class="panel">
    <div class="panel-header">
        <div>
            <p class="eyebrow"><?= $isStaffUpcoming ? 'Online schedule' : ($viewArchived ? 'Archived bookings' : ($viewHistory ? ($user['role'] !== 'client' ? 'Online & Walk-In' : 'History') : 'Upcoming')) ?></p>
            <?php if ($isStaffUpcoming): ?>
                <h2>Online Bookings</h2>
            <?php else: ?>
                <h1><?= $viewArchived ? 'Archived Appointments' : ($viewHistory ? 'Booking History' : 'Appointments') ?></h1>
            <?php endif; ?>
        </div>
        <div class="quick-actions">
            <?php if ($user['role'] === 'client'): ?>
            <button class="button button-small" type="button" onclick="openBookingModal()">Book a service</button>
            <?php endif; ?>
            <?php if ($viewArchived): ?>
                <a class="button button-small button-secondary" href="appointments.php">← Upcoming</a>
                <a class="button button-small button-secondary" href="appointments.php?view=history">History</a>
            <?php elseif ($viewHistory): ?>
                <a class="button button-small button-secondary" href="appointments.php">← Upcoming</a>
                <?php if (in_array($user['role'], ['admin', 'owner', 'veterinarian', 'staff'], true)): ?>
                    <a class="button button-small button-secondary" href="appointments.php?view=archived">Archived</a>
                <?php endif; ?>
            <?php else: ?>
            <?php if (in_array($user['role'], ['admin', 'owner', 'veterinarian', 'staff'], true)): ?>
                    <a class="button button-small button-secondary" href="appointments.php?view=archived">Archived</a>
                <?php endif; ?>
                <a class="button button-small button-secondary" href="appointments.php?view=history">History</a>
            <?php endif; ?>
        </div>
    </div>

    <?php if (!$viewHistory && !$viewArchived): ?>
    <div style="display:grid;grid-template-columns:<?= $user['role'] === 'client' ? '3fr 2fr' : '1fr' ?>;gap:16px;margin-bottom:20px;">

    <!-- ── Calendar Panel ── -->
    <div style="border:1.5px solid #e8ddd0;border-radius:14px;padding:20px;background:#fff;">
        <div style="display:flex;align-items:center;gap:8px;margin-bottom:12px;">
            <span style="font-size:1.1rem;">📅</span>
            <strong id="calMonthLabel" style="flex:1;font-size:1rem;"></strong>
            <button onclick="calPrev()" style="background:none;border:1.5px solid #e8ddd0;border-radius:8px;width:28px;height:28px;cursor:pointer;font-size:1rem;display:flex;align-items:center;justify-content:center;">‹</button>
            <button onclick="calNext()" style="background:none;border:1.5px solid #e8ddd0;border-radius:8px;width:28px;height:28px;cursor:pointer;font-size:1rem;display:flex;align-items:center;justify-content:center;">›</button>
            <span id="calAvailBadge" style="font-size:0.72rem;padding:3px 10px;background:#dcfce7;color:#16a34a;border-radius:20px;font-weight:700;">Available</span>
        </div>
        <div id="calGrid" style="display:grid;grid-template-columns:repeat(7,1fr);gap:7px;"></div>
    </div>

    <?php if ($user['role'] === 'client'): ?>
    <!-- ── Time Slots Panel ── -->
    <div style="border:1.5px solid #e8ddd0;border-radius:14px;padding:16px;background:#fff;">
        <div style="display:flex;align-items:center;gap:6px;margin-bottom:10px;">
            <span style="font-size:1.1rem;">🕐</span>
            <strong style="font-size:0.97rem;">Time Slots</strong>
        </div>
        <p id="calDateLabel" style="font-size:0.82rem;color:#9c8775;margin:0 0 12px;">Select a date to see available slots.</p>
        <div id="calSlots" style="display:grid;grid-template-columns:1fr 1fr;gap:8px;"></div>
        <p id="calSlotHint" style="display:none;font-size:0.78rem;color:#9c8775;margin-top:10px;text-align:center;">Click a slot to pre-fill the booking form.</p>
    </div>
    <?php endif; ?>

</div>
    <?php endif; ?>

    <?php if ($appointments): ?>
        <?php if (!$viewHistory && !$viewArchived): ?>
        <div class="appointment-date-filter" id="apptDateFilterBar" hidden>
            <span id="apptDateFilterLabel">Showing appointments for selected date</span>
            <button type="button" class="button button-small button-secondary" id="calClearBtn" onclick="calClear()">Show all dates</button>
        </div>
        <?php endif; ?>
        <div class="inv-search-bar" style="margin-bottom:12px;">
            <input type="search" id="apptSearch" placeholder="<?= $user['role'] === 'client' ? 'Search appointments...' : 'Search by client, pet, service, date or status...' ?>" oninput="searchAppointments(this.value)" autocomplete="off">
        </div>
    <?php endif; ?>

    <?php if (!$appointments): ?>
        <div class="success-card">
            <?php if ($viewArchived): ?>
                <h2>No archived appointments</h2>
                <p>Appointments you archive will appear here.</p>
            <?php elseif ($viewHistory): ?>
                <h2>No history yet</h2>
                <p><?= $user['role'] !== 'client' ? 'Completed online and walk-in appointments will appear here.' : 'Your completed and cancelled appointments will appear here.' ?></p>
            <?php else: ?>
                <h2>No bookings yet</h2>
                <p><?= $user['role'] === 'client' ? 'Your confirmation cards will appear here after you book a service.' : 'Upcoming online bookings will appear here.' ?></p>
            <?php endif; ?>
        </div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="appointment-table <?= $user['role'] === 'client' ? 'appointment-table-client' : 'appointment-table-staff' ?>">
                <thead>
                    <tr>
                        <th>Customer ID</th>
                        <th>Booking ID</th>
                        <th>Pet ID</th>
                        <?php if ($user['role'] !== 'client'): ?><th>Client</th><?php endif; ?>
                        <th>Pet</th>
                        <th>Service</th>
                        <?php if (($viewHistory || $viewArchived) && $user['role'] !== 'client'): ?><th class="appointment-type-cell">Type</th><?php endif; ?>
                        <th>Date</th>
                        <th>Time</th>
                        <th class="appointment-status-cell">Status</th>
                        <th class="appointment-details-cell">Details</th>
                        <th class="appointment-action-cell">Action</th>
                    </tr>
                </thead>
                <tbody id="appointmentsTbody">
                    <?php foreach ($appointments as $appointment): ?>
                        <tr data-appointment-date="<?= sanitize($appointment['appointment_date']) ?>">
                            <td data-label="Customer ID"><?= customer_identifier((int) $appointment['customer_number']) ?></td>
                            <td data-label="Booking ID"><?= sprintf('%04d', (int) $appointment['id']) ?></td>
                            <td data-label="Pet ID">PET<?= sprintf('%04d', (int) $appointment['pet_id']) ?></td>
                            <?php if ($user['role'] !== 'client'): ?><td data-label="Client"><?= sanitize($appointment['client_name']) ?></td><?php endif; ?>
                            <td data-label="Pet"><?= sanitize($appointment['pet_name']) ?></td>
                            <td data-label="Service"><?= sanitize($appointment['service_name']) ?></td>
                            <?php if (($viewHistory || $viewArchived) && $user['role'] !== 'client'): ?>
                                <td class="appointment-type-cell" data-label="Type">
                                    <?php if (!empty($appointment['is_walkin'])): ?>
                                        <span class="status-pill status-pill-checked-in" style="font-size:0.75rem;">Walk-In</span>
                                    <?php else: ?>
                                        <span class="status-pill status-pill-approved" style="font-size:0.75rem;">Online</span>
                                    <?php endif; ?>
                                </td>
                            <?php endif; ?>
                            <td data-label="Date"><?= sanitize($appointment['appointment_date']) ?></td>
                            <td data-label="Time"><?= sanitize(substr((string) $appointment['appointment_time'], 0, 5)) ?></td>
                            <td class="appointment-status-cell" data-label="Status"><span class="status-pill <?= status_pill_class($appointment['status']) ?>"><?= sanitize($appointment['status']) ?></span></td>
                            <td class="appointment-details-cell" data-label="Details">
                                <button class="table-action" onclick="viewDetail(<?= htmlspecialchars(json_encode([
                                    'appointmentId' => (int) $appointment['id'],
                                    'bookingId'   => sprintf('%04d', (int) $appointment['id']),
                                    'customerId'  => customer_identifier((int) $appointment['customer_number']),
                                    'petId'       => 'PET' . sprintf('%04d', (int) $appointment['pet_id']),
                                    'client'      => $appointment['client_name'] ?? null,
                                    'pet'         => $appointment['pet_name'],
                                    'service'     => $appointment['service_name'],
                                    'serviceKey'  => $appointment['service_key'] ?? '',
                                    'veterinarian' => $appointment['veterinarian_name'] ?? 'No preference',
                                    'date'        => $appointment['appointment_date'],
                                    'cancellationReason' => $appointment['cancellation_reason'] ?? '',
                                    'rejectionReason'    => $appointment['rejection_reason'] ?? '',
                                    'time'        => substr((string)$appointment['appointment_time'], 0, 5),
                                    'status'      => $appointment['status'],
                                    'veterinarianId' => $appointment['veterinarian_id'] !== null ? (int) $appointment['veterinarian_id'] : null,
                                    'notes'       => $appointment['notes'] ?? '',
                                    'medHistory'  => $appointment['medical_history_path'] ?? null,
                                    'clinical'    => $clinicalNotesMap[(int) $appointment['id']] ?? null,
                                    'additionalProducts' => $appointmentProductsMap[(int) $appointment['id']] ?? [],
                                ]), ENT_QUOTES) ?>)">View Details</button>
                            </td>
                            <td class="appointment-action-cell" data-label="Action">
                                <?php if ($user['role'] === 'client'): ?>
                                    <?php if (in_array($appointment['status'], ['Pending', 'Approved'], true)): ?>
                                        <button class="table-action table-action-muted"
                                                onclick="openCancelModal(<?= (int) $appointment['id'] ?>)">Cancel</button>
                                    <?php else: ?>
                                        <span class="pill-muted" style="font-size:0.78rem;">—</span>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <?php if ($viewArchived): ?>
                                        <form method="post" onsubmit="return openFormConfirm(this, 'Restore this appointment?', 'Restore')">
                                            <input type="hidden" name="restore_appointment" value="<?= (int) $appointment['id'] ?>">
                                            <button class="table-action" type="submit">Restore</button>
                                        </form>
                                    <?php elseif ($viewHistory): ?>
                                        <form method="post" onsubmit="return openFormConfirm(this, 'Archive this appointment?', 'Archive')">
                                            <input type="hidden" name="archive_appointment" value="<?= (int) $appointment['id'] ?>">
                                            <button class="table-action table-action-muted" type="submit">Archive</button>
                                        </form>
                                    <?php else: ?>
                                        <?php if (!empty($appointment['veterinarian_id']) && (!is_veterinarian_role($user['role']) || (int) $appointment['veterinarian_id'] !== (int) $user['id'])): ?>
                                            <span class="pill-muted" style="font-size:0.78rem;">Assigned to <?= sanitize($appointment['veterinarian_name'] ?? 'another veterinarian') ?></span>
                                        <?php else: ?>
                                        <form method="post">
                                            <input type="hidden" name="appointment_id" value="<?= (int) $appointment['id'] ?>">
                                            <input type="hidden" name="rejection_reason" value="">
                                            <select name="status" data-current-status="<?= sanitize($appointment['status']) ?>" onchange="submitOnlineStatusChange(this)">
                                                <option value="<?= sanitize($appointment['status']) ?>" selected disabled><?= sanitize($appointment['status']) ?></option>
                                                <?php
                                                $nextStatuses = match ($appointment['status']) {
                                                    'Pending' => empty($appointment['veterinarian_id']) && !is_veterinarian_role($user['role'])
                                                        ? ['Rejected' => 'Reject']
                                                        : ['Approved' => 'Approve', 'Rejected' => 'Reject'],
                                                    'Approved' => ['Checked In' => 'Checked In', 'Completed' => 'Completed'],
                                                    'Checked In' => ['Completed' => 'Completed'],
                                                    default => [],
                                                };
                                                foreach ($nextStatuses as $value => $label): ?>
                                                    <option value="<?= sanitize($value) ?>"><?= sanitize($label) ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </form>
                                        <?php endif; ?>
                                    <?php endif; ?>

                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php if (!$viewHistory): ?>
        <div class="success-card appointment-date-empty" id="apptDateEmpty" hidden>
            <h2>No appointments on this date</h2>
            <p>Choose another calendar date or show all dates.</p>
        </div>
        <?php endif; ?>
    <?php endif; ?>
</section>

    <?php if ($isStaffUpcoming): ?>
    <section class="panel">
        <div class="panel-header">
            <div>
                <p class="eyebrow">In-person</p>
                <h2>Walk-In Queue</h2>
            </div>
            <div class="quick-actions">
                <button class="button button-small button-secondary" onclick="openWalkinModal()">+ Walk-In</button>
            </div>
        </div>

        <?php if ($walkinAppointments): ?>
            <div class="inv-search-bar" style="margin-bottom:12px;">
                <input type="search" id="walkinSearch" placeholder="Search by client, pet, service, date or status…" oninput="searchWalkin(this.value)" autocomplete="off">
            </div>
        <?php endif; ?>

        <?php if (!$walkinAppointments): ?>
            <div class="success-card">
                <h2>No walk-ins yet</h2>
                <p>Walk-in appointments will appear here once created.</p>
            </div>
        <?php else: ?>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Client</th>
                        <th>Customer ID</th>
                        <th>Booking ID</th>
                        <th>Pet ID</th>
                        <th>Pet</th>
                        <th>Service</th>
                        <th>Date</th>
                        <th>Time</th>
                        <th>Status</th>
                        <th>Details</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody id="walkinTbody">
                    <?php foreach ($walkinAppointments as $wi): ?>
                    <tr>
                        <td><?= sanitize($wi['client_name']) ?></td>
                        <td><?= customer_identifier((int) $wi['customer_number']) ?></td>
                        <td><?= sprintf('%04d', (int) $wi['id']) ?></td>
                        <td>PET<?= sprintf('%04d', (int) $wi['pet_id']) ?></td>
                        <td><?= sanitize($wi['pet_name']) ?></td>
                        <td><?= sanitize($wi['service_name']) ?></td>
                        <td><?= sanitize($wi['appointment_date']) ?></td>
                        <td><?= sanitize(substr((string) $wi['appointment_time'], 0, 5)) ?></td>
                        <td><span class="status-pill <?= status_pill_class($wi['status']) ?>"><?= sanitize($wi['status']) ?></span></td>
                        <td>
                            <button class="table-action" onclick="viewDetail(<?= htmlspecialchars(json_encode([
                                'appointmentId' => (int) $wi['id'],
                                'bookingId'  => sprintf('%04d', (int) $wi['id']),
                                'customerId' => customer_identifier((int) $wi['customer_number']),
                                'petId'      => 'PET' . sprintf('%04d', (int) $wi['pet_id']),
                                'client'     => $wi['client_name'],
                                'pet'        => $wi['pet_name'],
                                'service'    => $wi['service_name'],
                                'serviceKey' => $wi['service_key'] ?? '',
                                'date'       => $wi['appointment_date'],
                                'time'       => substr((string) $wi['appointment_time'], 0, 5),
                                'status'     => $wi['status'],
                                'veterinarianId' => $wi['veterinarian_id'] !== null ? (int) $wi['veterinarian_id'] : null,
                                'notes'      => $wi['notes'] ?? '',
                                'medHistory' => $wi['medical_history_path'] ?? null,
                                'clinical'   => $clinicalNotesMap[(int) $wi['id']] ?? null,
                                'additionalProducts' => $appointmentProductsMap[(int) $wi['id']] ?? [],
                            ]), ENT_QUOTES) ?>)">View Details</button>
                        </td>
                        <td>
                            <form method="post">
                                <input type="hidden" name="appointment_id" value="<?= (int) $wi['id'] ?>">
                                <select name="status" onchange="this.form.submit()">
                                    <?php foreach (['Checked In', 'Completed'] as $s): ?>
                                        <option <?= $wi['status'] === $s ? 'selected' : '' ?>><?= $s ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </form>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </section>
        </div>
    <?php endif; ?>

    </div>
</section>
<!-- Cancel Confirmation Modal -->
<?php if ($user['role'] === 'client'): ?>
<div class="modal-overlay" id="cancelOverlay" onclick="if(event.target===this)closeCancelModal()">
    <div class="modal-card" style="max-width:420px;">
        <div class="modal-header">
            <div>
                <p class="eyebrow" style="margin:0 0 2px;color:#b91c1c;">Cancel Appointment</p>
                <h2 style="margin:0;">Are you sure?</h2>
            </div>
            <button class="modal-close" onclick="closeCancelModal()">&times;</button>
        </div>
        <div style="padding:0 24px 8px;">
            <p style="color:var(--muted);margin:0 0 16px;font-size:0.93rem;">This action cannot be undone. Please let us know why you're cancelling.</p>
            <label style="font-weight:700;font-size:0.88rem;">
                Reason for cancellation <span style="color:#b91c1c;">*</span>
                <textarea id="cancelReasonInput" rows="3" placeholder="e.g. Schedule conflict, pet is unwell…"
                          style="margin-top:6px;width:100%;box-sizing:border-box;"></textarea>
            </label>
            <p id="cancelReasonError" style="color:#b91c1c;font-size:0.82rem;margin:4px 0 0;display:none;">Please provide a reason before cancelling.</p>
        </div>
        <div style="padding:12px 24px 24px;display:flex;gap:10px;">
            <button class="button button-secondary" style="flex:1;" onclick="closeCancelModal()">Keep Appointment</button>
            <button class="button" style="flex:1;background:#b91c1c;border-color:#b91c1c;" onclick="submitCancel()">Yes, Cancel</button>
        </div>
    </div>
</div>
<form id="cancelForm" method="post" style="display:none;">
    <input type="hidden" name="appointment_id" id="cancelApptId">
    <input type="hidden" name="action" value="cancel">
    <input type="hidden" name="cancel_reason" id="cancelReasonField">
</form>
<?php endif; ?>

<?php if (in_array($user['role'], ['admin', 'owner', 'veterinarian', 'staff'], true)): ?>
<div class="modal-overlay" id="rejectOverlay" onclick="if(event.target===this)closeRejectModal()">
    <div class="modal-card" style="max-width:420px;">
        <div class="modal-header">
            <div>
                <p class="eyebrow" style="margin:0 0 2px;color:#b91c1c;">Reject Appointment</p>
                <h2 style="margin:0;">Are you sure?</h2>
            </div>
            <button class="modal-close" type="button" onclick="closeRejectModal()">&times;</button>
        </div>
        <div style="padding:0 24px 8px;">
            <p style="color:var(--muted);margin:0 0 12px;font-size:0.93rem;">Let the client know why this appointment is being rejected, such as when the selected time slot is not available.</p>
            <div style="display:flex;flex-wrap:wrap;gap:6px;margin-bottom:10px;">
                <button type="button" class="button button-small button-secondary"
                        onclick="setRejectionReason('Selected time slot is not available.')">
                    Time slot not available
                </button>
            </div>
            <label style="font-weight:700;font-size:0.88rem;">
                Reason for rejection <span style="color:#b91c1c;">*</span>
                <textarea id="rejectionReasonInput" rows="3" placeholder="e.g. Selected time slot is not available..."
                          style="margin-top:6px;width:100%;box-sizing:border-box;"></textarea>
            </label>
            <p id="rejectionReasonError" style="color:#b91c1c;font-size:0.82rem;margin:4px 0 0;display:none;">Please provide a reason before rejecting.</p>
        </div>
        <div style="padding:12px 24px 24px;display:flex;gap:10px;">
            <button class="button button-secondary" type="button" style="flex:1;" onclick="closeRejectModal()">Keep Appointment</button>
            <button class="button" type="button" style="flex:1;background:#b91c1c;border-color:#b91c1c;" onclick="submitRejection()">Yes, Reject</button>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- Detail Modal -->
<div class="modal-overlay" id="detailOverlay" onclick="closeDetail(event)">
    <div class="modal-card appt-modal-card">
        <div class="modal-header">
            <div>
                <p class="eyebrow" style="margin:0 0 2px;">Appointment</p>
                <h2 style="margin:0;">Details</h2>
            </div>
            <button class="modal-close" onclick="closeDetail()">&times;</button>
        </div>
        <div class="appt-detail-grid">
            <div class="appt-detail-row">
                <span class="appt-detail-label">Customer ID</span>
                <span class="appt-detail-value" id="detailCustomerId"></span>
            </div>
            <div class="appt-detail-row">
                <span class="appt-detail-label">Booking ID</span>
                <span class="appt-detail-value" id="detailBookingId"></span>
            </div>
            <div class="appt-detail-row">
                <span class="appt-detail-label">Pet ID</span>
                <span class="appt-detail-value" id="detailPetId"></span>
            </div>
            <div id="detailClient" class="appt-detail-row" style="display:none">
                <span class="appt-detail-label">Client</span>
                <span class="appt-detail-value" id="detailClientVal"></span>
            </div>
            <div class="appt-detail-row">
                <span class="appt-detail-label">Pet</span>
                <span class="appt-detail-value" id="detailPet"></span>
            </div>
            <div class="appt-detail-row">
                <span class="appt-detail-label">Service</span>
                <span class="appt-detail-value" id="detailService"></span>
            </div>
            <div class="appt-detail-row" id="detailVeterinarianRow">
                <span class="appt-detail-label">Preferred Veterinarian</span>
                <span class="appt-detail-value" id="detailVeterinarian"></span>
            </div>
            <div class="appt-detail-row">
                <span class="appt-detail-label">Date</span>
                <span class="appt-detail-value" id="detailDate"></span>
            </div>
            <div class="appt-detail-row">
                <span class="appt-detail-label">Time</span>
                <span class="appt-detail-value" id="detailTime"></span>
            </div>
            <div class="appt-detail-row appt-detail-status-row">
                <span class="appt-detail-label">Status</span>
                <span class="appt-detail-value"><span class="status-pill" id="detailStatus"></span><span id="detailCancellationReason" style="display:none;margin-top:6px;font-size:0.75rem;color:#8b8178;"></span><span id="detailRejectionReason" style="display:none;margin-top:6px;font-size:0.75rem;color:#8b8178;"></span></span>
            </div>
            <div class="appt-detail-row appt-detail-notes">
                <span class="appt-detail-label">Notes</span>
                <span class="appt-detail-value" id="detailNotes"></span>
            </div>
            <div class="appt-detail-row" id="detailMedRow" style="display:none;">
                <span class="appt-detail-label">Medical History</span>
                <span class="appt-detail-value"><a id="detailMedLink" href="#" target="_blank" class="med-history-link">View Attachment</a></span>
            </div>
        </div>
        <section id="detailClinicalRecord" class="appt-clinical-record" style="display:none;">
            <h3>Clinical visit results</h3>
            <div id="detailClinicalVet" class="appt-clinical-vet"></div>
            <div id="detailClinicalDiagnosisWrap" style="display:none;"><strong>Diagnosis</strong><p id="detailClinicalDiagnosis"></p></div>
            <div id="detailClinicalPrescriptionWrap" style="display:none;"><strong>Prescription</strong><p id="detailClinicalPrescription"></p></div>
            <div id="detailClinicalInfoWrap" style="display:none;"><strong>Other medical information</strong><p id="detailClinicalInfo"></p></div>
        </section>
        <section id="detailAdditionalProducts" class="appt-clinical-record" style="display:none;">
            <h3 id="detailAdditionalProductsTitle">Additional products for this visit</h3>
            <ul id="detailAdditionalProductsList" class="appt-additional-products-list"></ul>
        </section>
        <?php if (is_veterinarian_role($user['role'])): ?>
        <div class="appt-clinical-actions">
            <button type="button" class="button button-secondary" id="clinicalNotesToggle" style="display:none;" onclick="toggleClinicalForm()">Clinical notes / visit results</button>
            <button type="button" class="button button-secondary" id="additionalProductToggle" style="display:none;" onclick="toggleAdditionalProductForm()">Additional Product</button>
        </div>
        <form method="post" id="clinicalNotesForm" class="appt-clinical-form" style="display:none;">
            <input type="hidden" name="save_clinical_notes" value="1">
            <input type="hidden" name="appointment_id" id="clinicalAppointmentId">
            <input type="hidden" name="return_view" value="<?= $viewArchived ? 'archived' : ($viewHistory ? 'history' : '') ?>">
            <h3>Clinical notes / visit results <span>(optional)</span></h3>
            <label>Diagnosis <textarea name="diagnosis" id="clinicalDiagnosis" rows="2" maxlength="10000" placeholder="Diagnosis or assessment"></textarea></label>
            <label>Prescription <textarea name="prescription" id="clinicalPrescription" rows="2" maxlength="10000" placeholder="Medication, dosage, and instructions"></textarea></label>
            <label>Other medical information <textarea name="medical_info" id="clinicalMedicalInfo" rows="3" maxlength="10000" placeholder="Treatment, follow-up, precautions, or handling notes"></textarea></label>
            <p class="appt-clinical-help">Saved to this pet’s medical record so the care team can refer to it on future visits.</p>
            <button class="button" type="submit">Save visit results</button>
        </form>
        <form method="post" id="additionalProductForm" class="appt-clinical-form" style="display:none;">
            <input type="hidden" name="add_appointment_product" value="1">
            <input type="hidden" name="appointment_id" id="additionalProductAppointmentId">
            <input type="hidden" name="return_view" value="<?= $viewArchived ? 'archived' : ($viewHistory ? 'history' : '') ?>">
            <h3>Additional Product <span>(for this visit)</span></h3>
            <label>Product
                <select name="item_id" id="additionalProductItem" required>
                    <option value="">Select a product</option>
                    <?php foreach ($additionalProductInventory as $item): ?>
                    <option value="<?= (int) $item['id'] ?>" data-available="<?= (int) $item['quantity'] ?>" data-unit="<?= sanitize($item['unit']) ?>">
                        <?= sanitize($item['item_name']) ?> — <?= (int) $item['quantity'] ?> <?= sanitize($item['unit']) ?> available
                    </option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>Quantity <input type="number" name="quantity" id="additionalProductQuantity" min="1" step="1" required></label>
            <?php if (!$additionalProductInventory): ?><p class="appt-clinical-help">No active products are available in inventory.</p><?php endif; ?>
            <p class="appt-clinical-help">The quantity will be deducted from inventory when the appointment is completed.</p>
            <button class="button" type="submit" <?= !$additionalProductInventory ? 'disabled' : '' ?>>Add product</button>
        </form>
        <form method="post" id="removeAdditionalProductForm" style="display:none;">
            <input type="hidden" name="remove_appointment_product" value="1">
            <input type="hidden" name="product_usage_id" id="removeProductUsageId">
            <input type="hidden" name="return_view" value="<?= $viewArchived ? 'archived' : ($viewHistory ? 'history' : '') ?>">
        </form>
        <?php endif; ?>
    </div>
</div>

<style>
.appt-clinical-record,.appt-clinical-form { margin-top:16px; padding:14px; border:1px solid var(--border,#ead8c6); border-radius:14px; background:#fffaf3; }
.appt-clinical-record h3,.appt-clinical-form h3 { margin:0 0 10px; font-size:1rem; }
.appt-clinical-record h3 { color:#372b24; }
.appt-clinical-record > div:not(.appt-clinical-vet) { margin-top:9px; }
.appt-clinical-record p { margin:3px 0 0; white-space:pre-wrap; overflow-wrap:anywhere; }
.appt-clinical-vet,.appt-clinical-help,.appt-clinical-form h3 span { color:var(--muted,#81766d); font-size:.82rem; }
.appt-clinical-form label { display:block; margin:10px 0; font-weight:600; font-size:.88rem; }
.appt-clinical-form textarea { display:block; width:100%; margin-top:5px; padding:10px 12px; border:1px solid var(--border,#ead8c6); border-radius:10px; font:inherit; resize:vertical; box-sizing:border-box; }
.appt-clinical-actions { display:flex; flex-wrap:wrap; justify-content:center; gap:8px; margin-top:14px; }
.appt-clinical-actions > button { width:210px; min-height:42px; padding:10px 12px; text-align:center; }
.appt-clinical-help { margin:0 0 12px; }
.appt-additional-products-list { margin:0; padding-left:20px; }
.appt-additional-products-list li { display:flex; justify-content:space-between; align-items:center; gap:10px; margin:5px 0; }
.appt-additional-product-remove { flex:0 0 auto; width:22px; height:22px; border:1px solid var(--border,#ead8c6); border-radius:50%; background:#fff; color:#8b5e3c; cursor:pointer; }
</style>

<script>
const statusClassMap = {
    'Pending':    'status-pill-pending',
    'Approved':   'status-pill-approved',
    'Scheduled':  'status-pill-approved',
    'Checked In': 'status-pill-checked-in',
    'Completed':  'status-pill-completed',
    'Cancelled':  'status-pill-cancelled',
    'Rejected':   'status-pill-rejected',
};

const canEnterClinicalNotes = <?= is_veterinarian_role($user['role']) ? 'true' : 'false' ?>;
const currentClinicalUserId = <?= (int) $user['id'] ?>;

function setClinicalValue(id, value) {
    const element = document.getElementById(id);
    const wrap = document.getElementById(id + 'Wrap');
    if (element) element.textContent = value || '';
    if (wrap) wrap.style.display = value ? '' : 'none';
}

function toggleClinicalForm() {
    const form = document.getElementById('clinicalNotesForm');
    if (form) form.style.display = form.style.display === 'none' ? '' : 'none';
}

function toggleAdditionalProductForm() {
    const form = document.getElementById('additionalProductForm');
    if (form) form.style.display = form.style.display === 'none' ? '' : 'none';
}

function removeStagedAdditionalProduct(productUsageId) {
    if (!window.confirm('Remove this product from the appointment?')) return;
    document.getElementById('removeProductUsageId').value = productUsageId;
    document.getElementById('removeAdditionalProductForm').submit();
}

const additionalProductSelect = document.getElementById('additionalProductItem');
if (additionalProductSelect) {
    additionalProductSelect.addEventListener('change', () => {
        const option = additionalProductSelect.selectedOptions[0];
        const quantityInput = document.getElementById('additionalProductQuantity');
        quantityInput.max = option && option.dataset.available ? option.dataset.available : '';
        quantityInput.value = '';
    });
}

function setRejectionReason(text) {
    const reasonInput = document.getElementById('rejectionReasonInput');
    if (!reasonInput) return;
    reasonInput.value = text;
    document.getElementById('rejectionReasonError').style.display = 'none';
    reasonInput.focus();
}

function submitOnlineStatusChange(select) {
    const form = select.form;
    if (select.value === 'Rejected') {
        pendingRejectionForm = form;
        pendingRejectionSelect = select;
        document.getElementById('rejectionReasonInput').value = 'Selected time slot is not available.';
        document.getElementById('rejectionReasonError').style.display = 'none';
        document.getElementById('rejectOverlay').classList.add('modal-open');
        document.getElementById('rejectionReasonInput').focus();
        return;
    }
    form.submit();
}

let pendingRejectionForm = null;
let pendingRejectionSelect = null;

function closeRejectModal() {
    if (pendingRejectionSelect) pendingRejectionSelect.value = pendingRejectionSelect.dataset.currentStatus;
    pendingRejectionForm = null;
    pendingRejectionSelect = null;
    const overlay = document.getElementById('rejectOverlay');
    if (overlay) overlay.classList.remove('modal-open');
}

function submitRejection() {
    const reasonInput = document.getElementById('rejectionReasonInput');
    const reason = reasonInput.value.trim();
    if (!reason) {
        document.getElementById('rejectionReasonError').style.display = '';
        reasonInput.focus();
        return;
    }
    if (!pendingRejectionForm || !pendingRejectionSelect) return;
    pendingRejectionForm.querySelector('[name="rejection_reason"]').value = reason;
    const form = pendingRejectionForm;
    document.getElementById('rejectOverlay').classList.remove('modal-open');
    pendingRejectionForm = null;
    pendingRejectionSelect = null;
    form.submit();
}

function viewDetail(data) {
    document.getElementById('detailCustomerId').textContent = data.customerId || '—';
    document.getElementById('detailBookingId').textContent = data.bookingId;
    document.getElementById('detailPetId').textContent = data.petId;
    const clientRow = document.getElementById('detailClient');
    if (data.client) {
        clientRow.style.display = '';
        document.getElementById('detailClientVal').textContent = data.client;
    } else {
        clientRow.style.display = 'none';
    }
    document.getElementById('detailPet').textContent     = data.pet;
    document.getElementById('detailService').textContent = data.service;
    document.getElementById('detailVeterinarian').textContent = data.veterinarian || 'No preference';
    document.getElementById('detailVeterinarianRow').style.display = ['basic_grooming', 'full_grooming'].includes(data.serviceKey) ? 'none' : '';
    document.getElementById('detailDate').textContent    = data.date;
    document.getElementById('detailTime').textContent    = data.time;

    const statusEl = document.getElementById('detailStatus');
    statusEl.textContent = data.status;
    statusEl.className   = 'status-pill ' + (statusClassMap[data.status] || '');

    const cancellationReasonEl = document.getElementById('detailCancellationReason');
    if (data.status === 'Cancelled' && data.cancellationReason) {
        cancellationReasonEl.textContent = 'Reason: ' + data.cancellationReason;
        cancellationReasonEl.style.display = 'block';
    } else {
        cancellationReasonEl.textContent = '';
        cancellationReasonEl.style.display = 'none';
    }

    const rejectionReasonEl = document.getElementById('detailRejectionReason');
    if (data.status === 'Rejected' && data.rejectionReason) {
        rejectionReasonEl.textContent = 'Reason: ' + data.rejectionReason;
        rejectionReasonEl.style.display = 'block';
    } else {
        rejectionReasonEl.textContent = '';
        rejectionReasonEl.style.display = 'none';
    }

    document.getElementById('detailNotes').textContent = data.notes || '—';

    const medRow  = document.getElementById('detailMedRow');
    const medLink = document.getElementById('detailMedLink');
    if (data.medHistory) {
        medLink.href         = data.medHistory;
        medRow.style.display = '';
    } else {
        medRow.style.display = 'none';
    }

    const clinical = data.clinical || {};
    const clinicalSection = document.getElementById('detailClinicalRecord');
    const hasClinical = Boolean(clinical.diagnosis || clinical.prescription || clinical.medical_info);
    clinicalSection.style.display = hasClinical ? '' : 'none';
    document.getElementById('detailClinicalVet').textContent = clinical.clinical_veterinarian_name
        ? 'Recorded by ' + clinical.clinical_veterinarian_name
        : '';
    setClinicalValue('detailClinicalDiagnosis', clinical.diagnosis || '');
    setClinicalValue('detailClinicalPrescription', clinical.prescription || '');
    setClinicalValue('detailClinicalInfo', clinical.medical_info || '');

    const additionalProducts = Array.isArray(data.additionalProducts) ? data.additionalProducts : [];
    const additionalProductsSection = document.getElementById('detailAdditionalProducts');
    const additionalProductsList = document.getElementById('detailAdditionalProductsList');
    const additionalProductsTitle = document.getElementById('detailAdditionalProductsTitle');
    additionalProductsList.replaceChildren();
    additionalProductsTitle.textContent = data.status === 'Completed' ? 'Additional products used' : 'Additional products for this visit';
    additionalProducts.forEach(product => {
        const item = document.createElement('li');
        const description = document.createElement('span');
        description.textContent = `${product.item_name}: ${product.quantity} ${product.unit} - ${product.veterinarian_name}`;
        item.appendChild(description);
        if (data.status === 'Checked In' && Number(product.veterinarian_id) === currentClinicalUserId && Number(product.is_deducted) === 0) {
            const remove = document.createElement('button');
            remove.type = 'button';
            remove.className = 'appt-additional-product-remove';
            remove.textContent = 'x';
            remove.setAttribute('aria-label', 'Remove ' + product.item_name);
            remove.addEventListener('click', () => removeStagedAdditionalProduct(Number(product.id)));
            item.appendChild(remove);
        }
        additionalProductsList.appendChild(item);
    });
    additionalProductsSection.style.display = additionalProducts.length ? '' : 'none';

    const clinicalButton = document.getElementById('clinicalNotesToggle');
    const clinicalForm = document.getElementById('clinicalNotesForm');
    if (clinicalButton && clinicalForm) {
        const allowedStatus = ['Checked In', 'Completed'].includes(data.status);
        const assignedToOtherVet = data.veterinarianId !== null && Number(data.veterinarianId) !== currentClinicalUserId;
        const canOpenClinical = canEnterClinicalNotes && ['Approved', 'Checked In', 'Completed'].includes(data.status) && !assignedToOtherVet;
        clinicalButton.style.display = canOpenClinical ? '' : 'none';
        clinicalButton.disabled = !allowedStatus;
        clinicalButton.title = allowedStatus ? '' : 'Available after the appointment is checked in.';
        clinicalButton.textContent = !allowedStatus
            ? 'Available after check-in'
            : (hasClinical ? 'Edit clinical notes / visit results' : 'Clinical notes / visit results');
        clinicalForm.style.display = 'none';
        document.getElementById('clinicalAppointmentId').value = data.appointmentId || '';
        document.getElementById('clinicalDiagnosis').value = clinical.diagnosis || '';
        document.getElementById('clinicalPrescription').value = clinical.prescription || '';
        document.getElementById('clinicalMedicalInfo').value = clinical.medical_info || '';
    }

    const additionalProductButton = document.getElementById('additionalProductToggle');
    const additionalProductForm = document.getElementById('additionalProductForm');
    if (additionalProductButton && additionalProductForm) {
        const allowedStatus = data.status === 'Checked In';
        const assignedToOtherVet = data.veterinarianId !== null && Number(data.veterinarianId) !== currentClinicalUserId;
        const canAddProduct = canEnterClinicalNotes && allowedStatus && !assignedToOtherVet;
        additionalProductButton.style.display = canAddProduct ? '' : 'none';
        additionalProductForm.style.display = 'none';
        document.getElementById('additionalProductAppointmentId').value = data.appointmentId || '';
        document.getElementById('additionalProductItem').value = '';
        document.getElementById('additionalProductQuantity').value = '';
    }

    document.getElementById('detailOverlay').classList.add('modal-open');
}

function closeDetail(e) {
    if (!e || e.target === document.getElementById('detailOverlay')) {
        document.getElementById('detailOverlay').classList.remove('modal-open');
    }
}

document.addEventListener('keydown', e => { if (e.key === 'Escape') { closeDetail(); closeCancelModal(); closeRejectModal(); } });

function openCancelModal(apptId) {
    document.getElementById('cancelApptId').value = apptId;
    document.getElementById('cancelReasonInput').value = '';
    document.getElementById('cancelReasonError').style.display = 'none';
    document.getElementById('cancelOverlay').classList.add('modal-open');
}
function closeCancelModal() {
    document.getElementById('cancelOverlay').classList.remove('modal-open');
}
function submitCancel() {
    const reason = document.getElementById('cancelReasonInput').value.trim();
    if (!reason) {
        document.getElementById('cancelReasonError').style.display = '';
        return;
    }
    document.getElementById('cancelReasonField').value = reason;
    document.getElementById('cancelForm').submit();
}

function openBookingModal() {
    if (!calSelectedDate || !calSelectedTime || !document.getElementById('modalBookDate')?.value || !document.getElementById('modalBookTime')?.value) {
        const host = document.getElementById('liveNotificationToasts');
        if (host) {
            const toast = document.createElement('article');
            toast.className = 'live-notification-toast';
            const title = document.createElement('strong');
            title.textContent = 'Choose a date and time';
            const message = document.createElement('p');
            message.textContent = 'Select an available date and time slot before opening the booking form.';
            const close = document.createElement('button');
            close.type = 'button';
            close.className = 'live-notification-close';
            close.setAttribute('aria-label', 'Dismiss notification');
            close.textContent = '×';
            close.onclick = () => toast.remove();
            toast.append(close, title, message);
            host.appendChild(toast);
            window.setTimeout(() => toast.remove(), 8000);
        }
        return;
    }
    document.getElementById('bookingOverlay').classList.add('modal-open');
}

document.addEventListener('DOMContentLoaded', () => {
    const requestedService = new URLSearchParams(window.location.search).get('service');
    const firstServiceSelect = bookingServiceSelects()[0];
    if (firstServiceSelect && requestedService && Array.from(firstServiceSelect.options).some(option => option.value === requestedService)) {
        firstServiceSelect.value = requestedService;
        updateServiceAgreement();
        updateBookingDuration();
    }
    if (new URLSearchParams(window.location.search).get('book') === '1') openBookingModal();
});

function closeBookingModal() {
    document.getElementById('bookingOverlay').classList.remove('modal-open');
}

function searchAppointments(q) {
    appointmentSearchQuery = q.trim().toLowerCase();
    filterTableByDate(calSelectedDate);
}

function searchWalkin(q) {
    const query = q.trim().toLowerCase();
    document.querySelectorAll('#walkinTbody tr').forEach(row => {
        row.style.display = row.textContent.toLowerCase().includes(query) ? '' : 'none';
    });
}

/* ══════════════════════════════════════
   Booking Calendar + Time Slots
══════════════════════════════════════ */
const calAllBookings = <?= json_encode($calAllBookings, JSON_HEX_TAG) ?>;
const calStaffFilterMode = <?= $isStaffUpcoming ? 'true' : 'false' ?>;

const calTimeSlots = [
    { label: '8:00 AM',  value: '08:00' },
    { label: '8:30 AM',  value: '08:30' },
    { label: '9:00 AM',  value: '09:00' },
    { label: '9:30 AM',  value: '09:30' },
    { label: '10:00 AM', value: '10:00' },
    { label: '10:30 AM', value: '10:30' },
    { label: '11:00 AM', value: '11:00' },
    { label: '11:30 AM', value: '11:30' },
    { label: '1:00 PM',  value: '13:00' },
    { label: '1:30 PM',  value: '13:30' },
    { label: '2:00 PM',  value: '14:00' },
    { label: '2:30 PM',  value: '14:30' },
    { label: '3:00 PM',  value: '15:00' },
    { label: '3:30 PM',  value: '15:30' },
    { label: '4:00 PM',  value: '16:00' },
];

const calMonthNamesLong = ['January','February','March','April','May','June','July','August','September','October','November','December'];

let calYear, calMonth, calSelectedDate = null, calSelectedTime = null;
let appointmentSearchQuery = '';

function calBookedTimes(dateStr) {
    return calAllBookings[dateStr] || [];
}

function calTodayString() {
    const now = new Date();
    return [now.getFullYear(), String(now.getMonth() + 1).padStart(2, '0'), String(now.getDate()).padStart(2, '0')].join('-');
}

function calNowMinutes() {
    const now = new Date();
    return now.getHours() * 60 + now.getMinutes();
}

function calDateUnavailable(dateStr) {
    return dateStr < calTodayString() || (dateStr === calTodayString() && calNowMinutes() >= 16 * 60);
}

function calSlotHasPassed(dateStr, slotVal) {
    const slotMinutes = Number(slotVal.slice(0, 2)) * 60 + Number(slotVal.slice(3, 5));
    return dateStr < calTodayString() || (dateStr === calTodayString() && slotMinutes <= calNowMinutes());
}

function calSlotConflictsWithService(dateStr, slotVal, serviceKey) {
    const slotStart = Number(slotVal.slice(0, 2)) * 60 + Number(slotVal.slice(3, 5));
    const candidateDuration = Number(bookingServiceDurations[serviceKey] || 60);
    const veterinarianValue = document.getElementById('bookVeterinarianSelect')?.value || '';
    const selectedVeterinarianId = veterinarianValue ? Number(veterinarianValue) : null;
    return calBookedTimes(dateStr).some(appointment => {
        const sameServiceWithoutAssignment = appointment.serviceKey === serviceKey && !appointment.veterinarianId;
        if (selectedVeterinarianId) {
            if (appointment.veterinarianId !== selectedVeterinarianId && !sameServiceWithoutAssignment) return false;
        } else if (appointment.serviceKey !== serviceKey) {
            return false;
        }
        const bookedStart = Number(appointment.time.slice(0, 2)) * 60 + Number(appointment.time.slice(3, 5));
        const bookedEnd = bookedStart + Number(appointment.duration || 60);
        const candidateEnd = slotStart + candidateDuration;
        return slotStart < bookedEnd && bookedStart < candidateEnd;
    });
}

function calIsSlotFree(dateStr, slotVal) {
    const selectedServices = bookingServiceSelects().map(select => select.value).filter(Boolean);
    if (selectedServices.length) return !selectedServices.some(serviceKey => calSlotConflictsWithService(dateStr, slotVal, serviceKey));
    return Object.keys(bookingServiceDurations).some(serviceKey => !calSlotConflictsWithService(dateStr, slotVal, serviceKey));
}

function refreshCalendarAvailability() {
    if (!Number.isInteger(calYear) || !Number.isInteger(calMonth)) return;
    const serviceKeys = bookingServiceSelects().map(select => select.value).filter(Boolean);
    const veterinarianField = document.getElementById('preferredVeterinarianField');
    const veterinarianSelect = document.getElementById('bookVeterinarianSelect');
    const hasVeterinaryService = serviceKeys.some(serviceKey => !['basic_grooming', 'full_grooming'].includes(serviceKey));
    if (veterinarianField) veterinarianField.hidden = !hasVeterinaryService;
    if (!hasVeterinaryService && veterinarianSelect) veterinarianSelect.value = '';
    if (calSelectedDate && calSelectedTime && !calIsSlotFree(calSelectedDate, calSelectedTime)) {
        calSelectedTime = null;
        selectFirstAvailableBookingSlot();
    }
    buildCalendar(calYear, calMonth);
    renderTimeSlots();
}

function calAvailableSlotCount(dateStr) {
    return calTimeSlots.filter(slot =>
        !calSlotHasPassed(dateStr, slot.value) && calIsSlotFree(dateStr, slot.value)
    ).length;
}

function calDayFull(dateStr) {
    return calAvailableSlotCount(dateStr) === 0;
}

function buildCalendar(y, m) {
    calYear = y; calMonth = m;
    const grid = document.getElementById('calGrid');
    if (!grid) return;
    document.getElementById('calMonthLabel').textContent = calMonthNamesLong[m] + ' ' + y;

    grid.innerHTML = '';
    ['Su','Mo','Tu','We','Th','Fr','Sa'].forEach(d => {
        const h = document.createElement('div');
        h.textContent = d;
        h.style.cssText = 'text-align:center;font-size:0.68rem;font-weight:700;color:#a0aec0;padding:4px 0;';
        grid.appendChild(h);
    });

    const firstDay    = new Date(y, m, 1).getDay();
    const daysInMonth = new Date(y, m + 1, 0).getDate();
    const todayStr    = calTodayString();

    // Blank cells before first day
    for (let i = 0; i < firstDay; i++) grid.appendChild(document.createElement('div'));

    let monthHasOpen = false;

    for (let d = 1; d <= daysInMonth; d++) {
        const dateStr = y + '-' + String(m+1).padStart(2,'0') + '-' + String(d).padStart(2,'0');
        const isSunday = new Date(y, m, d).getDay() === 0;
        const isPast  = calDateUnavailable(dateStr);
        const isSel   = dateStr === calSelectedDate;
        const availableSlotCount = !isPast && !isSunday ? calAvailableSlotCount(dateStr) : 0;
        const isFull  = !isPast && !isSunday && availableSlotCount === 0;
        const isOpen  = !isPast && !isFull;
        const appointmentCount = calBookedTimes(dateStr).length;
        const canSelectDate = (!isPast && !isFull && !isSunday) || (calStaffFilterMode && appointmentCount > 0);
        if (isOpen && !isSunday) monthHasOpen = true;

        const cell = document.createElement('div');
        let bg = '#fff', border = '1.5px solid #e8ddd0', color = '#1a1a1a', stateLabel = '', labelColor = '#64748b';

        if (isSunday)     { bg = '#fee2e2'; border = '1.5px solid #fca5a5'; color = '#dc2626'; stateLabel = 'Closed'; labelColor = '#dc2626'; }
        else if (isPast)  { bg = '#f9f9f9'; border = '1.5px solid #f0ece8'; color = '#c5bfb8'; }
        else if (isSel)   { bg = '#2563eb'; border = '1.5px solid #2563eb'; color = '#fff'; stateLabel = 'Selected'; labelColor = 'rgba(255,255,255,0.85)'; }
        else if (isFull)  { bg = '#fee2e2'; border = '1.5px solid #fca5a5'; color = '#dc2626'; stateLabel = 'Full'; labelColor = '#ef4444'; }
        cell.style.cssText = `text-align:center;padding:10px 4px 9px;border-radius:11px;cursor:${canSelectDate ? 'pointer' : 'default'};border:${border};background:${bg};color:${color};transition:all .13s;`;

        const numEl = document.createElement('div');
        numEl.textContent = d;
        numEl.style.cssText = 'font-size:0.88rem;font-weight:700;line-height:1;';
        cell.appendChild(numEl);

        if (stateLabel) {
            const lbl = document.createElement('div');
            lbl.textContent = stateLabel;
            lbl.style.cssText = `font-size:0.58rem;margin-top:4px;color:${labelColor};font-weight:600;line-height:1.1;`;
            cell.appendChild(lbl);
        }
        if (!isPast && !isSunday) {
            const slotsLabel = document.createElement('div');
            slotsLabel.textContent = availableSlotCount + ' slot' + (availableSlotCount === 1 ? '' : 's') + ' available';
            slotsLabel.style.cssText = `font-size:0.55rem;margin-top:3px;color:${isSel ? 'rgba(255,255,255,0.9)' : (isFull ? '#dc2626' : '#728078')};font-weight:600;line-height:1.1;`;
            cell.appendChild(slotsLabel);
        }
        if (appointmentCount > 0 && !isPast && !isSunday) {
            const appointmentsLabel = document.createElement('div');
            appointmentsLabel.textContent = appointmentCount + ' appt' + (appointmentCount === 1 ? '' : 's');
            appointmentsLabel.style.cssText = `font-size:0.52rem;margin-top:2px;color:${isSel ? 'rgba(255,255,255,0.82)' : '#9a8776'};line-height:1.1;`;
            cell.appendChild(appointmentsLabel);
        }

        if (canSelectDate) {
            cell.onmouseenter = () => { if (!isSel) cell.style.background = '#eff6ff'; };
            cell.onmouseleave = () => { if (!isSel) cell.style.background = bg; };
            cell.onclick = () => {
                calSelectedDate = isSel ? null : dateStr;
                calSelectedTime = null;
                buildCalendar(calYear, calMonth);
                renderTimeSlots();
                prefillBookingForm(calSelectedDate, null);
                filterTableByDate(calSelectedDate);
            };
        }

        grid.appendChild(cell);
    }

    // Update Available badge
    const badge = document.getElementById('calAvailBadge');
    if (badge) {
        badge.textContent  = monthHasOpen ? 'Available' : 'Full';
        badge.style.background = monthHasOpen ? '#dcfce7' : '#fee2e2';
        badge.style.color      = monthHasOpen ? '#16a34a' : '#dc2626';
    }
}

function renderTimeSlots() {
    const box   = document.getElementById('calSlots');
    const label = document.getElementById('calDateLabel');
    const hint  = document.getElementById('calSlotHint');
    if (!box) return;

    if (!calSelectedDate) {
        label.textContent = 'Select a date to see available slots.';
        box.innerHTML = '';
        if (hint) hint.style.display = 'none';
        return;
    }

    const parts = calSelectedDate.split('-');
    const dObj  = new Date(Number(parts[0]), Number(parts[1]) - 1, Number(parts[2]));
    label.textContent = 'Selected date: ' + calMonthNamesLong[dObj.getMonth()] + ' ' + dObj.getDate() + ', ' + dObj.getFullYear();
    if (hint) hint.style.display = '';

    box.innerHTML = '';
    calTimeSlots.forEach(slot => {
        const free = !calSlotHasPassed(calSelectedDate, slot.value) && calIsSlotFree(calSelectedDate, slot.value);
        const isSel = slot.value === calSelectedTime;
        const selectedServices = bookingServiceSelects().map(select => select.value).filter(Boolean);
        const hasServiceConflict = selectedServices.some(serviceKey => calSlotConflictsWithService(calSelectedDate, slot.value, serviceKey));
        const btn   = document.createElement('button');
        btn.textContent = slot.label + (hasServiceConflict ? ' · Booked' : '');
        btn.disabled    = !free;

        let bg = '#fff', border = '1.5px solid #e2e8f0', color = '#1a1a1a';
        if (isSel)  { bg = '#2563eb'; border = '1.5px solid #2563eb'; color = '#fff'; }
        else if (!free) { bg = '#f8f8f8'; color = '#c5bfb8'; border = '1.5px solid #efefef'; }

        btn.style.cssText = `padding:10px 6px;border-radius:10px;border:${border};background:${bg};color:${color};font-size:0.82rem;font-weight:600;cursor:${free ? 'pointer' : 'not-allowed'};font-family:inherit;transition:all .12s;`;

        if (free) {
            btn.onmouseenter = () => { if (!isSel) { btn.style.background = '#eff6ff'; btn.style.borderColor = '#93c5fd'; } };
            btn.onmouseleave = () => { if (!isSel) { btn.style.background = bg; btn.style.borderColor = '#e2e8f0'; } };
            btn.onclick = () => {
                calSelectedTime = isSel ? null : slot.value;
                const slotNotice = document.getElementById('bookingSlotNotice');
                if (slotNotice) slotNotice.style.display = 'none';
                renderTimeSlots();
                prefillBookingForm(calSelectedDate, calSelectedTime);
            };
        }

        box.appendChild(btn);
    });
}

function prefillBookingForm(date, time) {
    // Pre-fill client booking modal date/time
    const bookDate = document.getElementById('modalBookDate');
    const bookTime = document.getElementById('modalBookTime');
    if (bookDate) bookDate.value = date || '';
    if (bookTime) bookTime.value = date && time ? time : '';
    if (date && bookDate && typeof enforceTimeMin === 'function') enforceTimeMin('modalBookDate','modalBookTime');
    if (date && typeof updateBookingDuration === 'function') updateBookingDuration();
    if (!date) return;
    // Pre-fill walk-in form date/time (for staff)
    const wiDate = document.getElementById('walkinDate');
    const wiTime = document.getElementById('walkinTime');
    if (wiDate) { wiDate.value = date; if (typeof enforceTimeMin === 'function') enforceTimeMin('walkinDate','walkinTime'); }
    if (wiTime && time) wiTime.value = time;
}

function filterTableByDate(dateStr) {
    const tbody = document.getElementById('appointmentsTbody');
    const rows = tbody ? Array.from(tbody.querySelectorAll('tr')) : [];
    const bar = document.getElementById('apptDateFilterBar');
    const label = document.getElementById('apptDateFilterLabel');
    const clearBtn = document.getElementById('calClearBtn');
    const emptyState = document.getElementById('apptDateEmpty');
    if (bar) bar.hidden = !dateStr;
    if (clearBtn) clearBtn.hidden = !dateStr;
    if (label && dateStr) {
        const [year, month, day] = dateStr.split('-').map(Number);
        const formattedDate = new Date(year, month - 1, day).toLocaleDateString(undefined, { month: 'short', day: 'numeric', year: 'numeric' });
        label.textContent = 'Showing appointments for ' + formattedDate;
    }
    let visibleRows = 0;
    rows.forEach(row => {
        const matchesDate = !dateStr || row.dataset.appointmentDate === dateStr;
        const matchesSearch = row.textContent.toLowerCase().includes(appointmentSearchQuery);
        const isVisible = matchesDate && matchesSearch;
        row.style.display = isVisible ? '' : 'none';
        if (isVisible) visibleRows++;
    });
    if (emptyState) emptyState.hidden = !dateStr || visibleRows > 0;
}

function calPrev()  { calMonth === 0  ? (calMonth = 11, calYear--) : calMonth--; calSelectedDate = null; calSelectedTime = null; buildCalendar(calYear, calMonth); renderTimeSlots(); filterTableByDate(null); }
function calNext()  { calMonth === 11 ? (calMonth = 0,  calYear++) : calMonth++; calSelectedDate = null; calSelectedTime = null; buildCalendar(calYear, calMonth); renderTimeSlots(); filterTableByDate(null); }
function calToday() { const n = new Date(); calSelectedDate = null; calSelectedTime = null; buildCalendar(n.getFullYear(), n.getMonth()); renderTimeSlots(); filterTableByDate(null); }
function calClear() { calSelectedDate = null; calSelectedTime = null; buildCalendar(calYear, calMonth); renderTimeSlots(); filterTableByDate(null); }

function selectFirstAvailableBookingSlot() {
    if (calSelectedDate && calSelectedTime && !calSlotHasPassed(calSelectedDate, calSelectedTime) && calIsSlotFree(calSelectedDate, calSelectedTime)) {
        prefillBookingForm(calSelectedDate, calSelectedTime);
        return;
    }

    const start = new Date();
    start.setHours(0, 0, 0, 0);
    for (let offset = 0; offset < 366; offset++) {
        const date = new Date(start);
        date.setDate(start.getDate() + offset);
        if (date.getDay() === 0) continue;
        const dateStr = [date.getFullYear(), String(date.getMonth() + 1).padStart(2, '0'), String(date.getDate()).padStart(2, '0')].join('-');
        const firstSlot = calTimeSlots.find(slot => !calSlotHasPassed(dateStr, slot.value) && calIsSlotFree(dateStr, slot.value));
        if (!firstSlot) continue;

        calSelectedDate = dateStr;
        calSelectedTime = firstSlot.value;
        calYear = date.getFullYear();
        calMonth = date.getMonth();
        buildCalendar(calYear, calMonth);
        renderTimeSlots();
        prefillBookingForm(calSelectedDate, calSelectedTime);
        filterTableByDate(calSelectedDate);
        return;
    }
}

document.addEventListener('DOMContentLoaded', () => {
    const n = new Date();
    buildCalendar(n.getFullYear(), n.getMonth());
    renderTimeSlots();
    window.setInterval(() => {
        if (calSelectedDate && calDateUnavailable(calSelectedDate)) {
            calSelectedDate = null;
            calSelectedTime = null;
            filterTableByDate(null);
        }
        buildCalendar(calYear, calMonth);
        renderTimeSlots();
    }, 60000);
});

const bookingServiceDurations = <?= json_encode(array_combine(array_keys($allServices), array_map('service_duration_minutes', array_keys($allServices))), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
const serviceAgreements = {
    basic_grooming:    'I understand that my pet will be handled with care during the grooming session. I consent to the Basic Grooming procedure and acknowledge that Special Pets Clinic is not liable for any pre-existing skin or coat conditions discovered during the service.',
    full_grooming:     'I consent to the Full Grooming package, which includes bathing, trimming, and coat treatment. I acknowledge that Special Pets Clinic is not liable for any pre-existing skin, coat, or health conditions discovered during the session.',
    vaccination:       'I consent to the vaccination of my pet. I understand that mild side effects such as lethargy or swelling at the injection site may occur. I confirm that my pet\'s prior vaccination history has been fully disclosed to the clinic.',
    consultation:      'I consent to a veterinary consultation for my pet. I understand that the veterinarian\'s assessment is advisory, and I take responsibility for following any prescribed treatment or recommendations.',
    deworming:         'I consent to the deworming procedure for my pet. I confirm that my pet has not previously shown adverse reactions to deworming medication. I understand that mild digestive side effects may occur after treatment.',
    ultrasound:        'I consent to the ultrasound diagnostic procedure for my pet. I understand that ultrasound is a non-invasive diagnostic tool, and the results will be interpreted by the veterinarian.',
    delivery:          'I consent to the delivery procedure (Cesarean or Normal) for my pet. I acknowledge the surgical risks involved and authorize the veterinary team to perform all necessary procedures to ensure the safety of my pet and offspring.',
    fecal_smear:       'I consent to a Direct Fecal Smear examination for my pet. I understand that the collected sample will be used for diagnostic purposes only and results will be provided by the veterinarian.',
    kapon:             'I consent to the neutering/spaying (Kapon) procedure for my pet. I understand the surgical risks and post-operative care requirements, and I confirm that my pet is in suitable health for anesthesia.',
    skin_scraping:     'I consent to the skin scraping diagnostic procedure. I understand it may cause minor discomfort to my pet and that the sample will be used solely for diagnostic analysis.',
    blood_testing:     'I consent to blood collection from my pet for diagnostic testing. I understand that the results will be reviewed and interpreted by the veterinarian.',
    smear_testing:     'I consent to the smear test procedure for my pet. I understand that the collected sample will be used for microscopic examination and diagnostic purposes.',
    oral_prophylaxis:  'I consent to the dental cleaning (Oral Prophylaxis) procedure for my pet. I understand that sedation or anesthesia may be required for a thorough and safe cleaning.',
    progesterone_test: 'I consent to the progesterone hormone test for my pet for breeding assessment purposes. I understand the procedure involves blood collection and results will be provided by the veterinarian.',
};

function updateServiceAgreement() {
    const block   = document.getElementById('serviceAgreementBlock');
    const textEl  = document.getElementById('serviceAgreementText');
    const checkbox = document.getElementById('agreeCheckbox');

    const agreementTexts = bookingServiceSelects().map(select => serviceAgreements[select.value]).filter(Boolean);
    if (agreementTexts.length) {
        textEl.textContent   = [...new Set(agreementTexts)].join(' ');
        block.style.display  = '';
        checkbox.checked     = false;
    } else {
        block.style.display  = 'none';
    }
    toggleConfirmBtn();
}

function toggleConfirmBtn() {
    const checkbox = document.getElementById('agreeCheckbox');
    const btn      = document.getElementById('bookConfirmBtn');
    const needsAgreement = bookingServiceSelects().some(select => serviceAgreements[select.value]);
    checkbox.required = Boolean(needsAgreement);
    checkbox.title = 'Please agree to the service terms before booking.';
    btn.disabled = false;
}
function bookingPetSelects() {
    return [...document.querySelectorAll('#bookingPetFields select[name="booking_pet_ids[]"]')];
}
function bookingServiceSelects() {
    return [...document.querySelectorAll('#bookingPetFields select[name="booking_service_keys[]"]')];
}
function syncBookingPetChoices() {
    // A pet may be selected in multiple rows to book different services for it.
}
function addBookingPetField() {
    const container = document.getElementById('bookingPetFields');
    const selects = bookingPetSelects();
    if (selects.length >= 3) return;
    const row = document.createElement('div');
    row.className = 'booking-pet-row';
    const label = document.createElement('label');
    label.className = 'booking-pet-field';
    label.append(document.createTextNode(`Pet ${selects.length + 1}`));
    const select = selects[0].cloneNode(true);
    select.value = '';
    select.onchange = () => { updateBookingDuration(); syncBookingPetChoices(); };
    label.appendChild(select);
    const serviceLabel = document.createElement('label');
    serviceLabel.className = 'booking-pet-field';
    serviceLabel.append(document.createTextNode('Service'));
    const serviceSelect = bookingServiceSelects()[0].cloneNode(true);
    serviceSelect.value = bookingServiceSelects().at(-1)?.value || '';
    serviceSelect.onchange = () => { updateServiceAgreement(); updateBookingDuration(); };
    serviceLabel.appendChild(serviceSelect);
    const remove = document.createElement('button');
    remove.type = 'button';
    remove.className = 'booking-pet-remove';
    remove.textContent = '×';
    remove.title = `Remove pet ${selects.length + 1}`;
    remove.setAttribute('aria-label', `Remove pet ${selects.length + 1}`);
    remove.addEventListener('click', () => {
        row.remove();
        bookingPetSelects().forEach((field, index) => {
            field.closest('.booking-pet-row').querySelector('.booking-pet-field').firstChild.textContent = `Pet ${index + 1}`;
        });
        updateAddPetButton();
        syncBookingPetChoices();
        updateBookingDuration();
    });
    row.append(label, serviceLabel, remove);
    container.appendChild(row);
    updateAddPetButton();
    syncBookingPetChoices();
    updateBookingDuration();
}
function updateAddPetButton() {
    const button = document.getElementById('addBookingPetBtn');
    const count = bookingPetSelects().length;
    button.disabled = count >= 3;
    button.textContent = count >= 3 ? 'Maximum 3 services' : '+ Add Pet';
}
function updateBookingDuration() {
    const serviceSelects = bookingServiceSelects();
    const selectedRows = bookingPetSelects().map((petSelect, index) => ({ pet: petSelect.value, service: serviceSelects[index]?.value || '' })).filter(row => row.pet && row.service);
    const totalMinutes = selectedRows.reduce((sum, row) => sum + Number(bookingServiceDurations[row.service] || 0), 0);
    const hint = document.getElementById('bookingDurationHint');
    const time = document.getElementById('modalBookTime');
    if (selectedRows.length) {
        hint.textContent = `Estimated duration: ${totalMinutes} minutes for ${selectedRows.length} service${selectedRows.length === 1 ? '' : 's'}.`;
        const startMinutes = time.value ? Number(time.value.slice(0, 2)) * 60 + Number(time.value.slice(3, 5)) : 0;
        const date = document.getElementById('modalBookDate').value;
        const exceedsClosingTime = time.value && startMinutes + totalMinutes > 18 * 60;
        const conflicts = date && time.value && selectedRows.some(row => calSlotConflictsWithService(date, time.value, row.service));
        time.setCustomValidity(exceedsClosingTime
            ? 'This booking would end after the clinic closes at 6:00 PM.'
            : conflicts ? 'This veterinarian or service already has an overlapping appointment at that time.' : '');
    } else {
        hint.textContent = 'Select a service and pet to see the estimated duration.';
        time.setCustomValidity('');
    }
    refreshCalendarAvailability();
}
document.addEventListener('DOMContentLoaded', () => {
    const form = document.getElementById('clientBookingForm');
    if (form) {
        form.addEventListener('invalid', event => {
            form.classList.add('booking-form-needs-input');
            if (event.target?.id === 'modalBookDate' || event.target?.id === 'modalBookTime') {
                const slotNotice = document.getElementById('bookingSlotNotice');
                if (slotNotice) slotNotice.style.display = 'block';
            }
        }, true);
        form.addEventListener('submit', event => {
            if (!calSelectedDate || !calSelectedTime || !document.getElementById('modalBookDate')?.value || !document.getElementById('modalBookTime')?.value) {
                event.preventDefault();
                const slotNotice = document.getElementById('bookingSlotNotice');
                if (slotNotice) slotNotice.style.display = 'block';
                document.getElementById('calSlots')?.scrollIntoView({ behavior: 'smooth', block: 'center' });
            }
        });
        document.getElementById('modalBookTime').addEventListener('input', updateBookingDuration);
        updateAddPetButton();
    }
});
</script>
<?php if ($user['role'] === 'client'): ?>
<div class="modal-overlay" id="bookingOverlay" onclick="if(event.target===this)this.classList.remove('modal-open')">
    <div class="modal-card">
        <div class="modal-header">
            <div>
                <p class="eyebrow" style="margin:0 0 2px;">New Booking</p>
                <h2 style="margin:0;">Book a Service</h2>
            </div>
            <button class="modal-close" onclick="document.getElementById('bookingOverlay').classList.remove('modal-open')">&times;</button>
        </div>
        <?php if (!$pets): ?>
            <p class="empty-state">Add a pet from your <a href="dashboard.php">dashboard</a> before booking.</p>
        <?php else: ?>
        <form class="stack-form" method="post" enctype="multipart/form-data" id="clientBookingForm">
            <input type="hidden" name="book_appointment" value="1">
            <div id="bookingPetFields">
            <div class="booking-pet-row"><label class="booking-pet-field">
                Pet 1
                <select name="booking_pet_ids[]" required title="Please select a pet." onchange="updateBookingDuration(); syncBookingPetChoices();">
                    <option value="">Select a pet</option>
                    <?php foreach ($pets as $pet): ?>
                        <option value="<?= (int) $pet['id'] ?>">
                            <?= sanitize($pet['name']) ?> — <?= sanitize($pet['pet_type']) ?><?= $pet['age'] ? ' • ' . (int)$pet['age'] . ' ' . sanitize($pet['age_unit'] ?? 'years') : '' ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </label><label class="booking-pet-field">
                Service
                <select name="booking_service_keys[]" required title="Please select a service." onchange="updateServiceAgreement(); updateBookingDuration();">
                    <option value="">Select a service</option>
                    <?php foreach ($allServices as $key => $svc): ?>
                        <option value="<?= sanitize($key) ?>"><?= sanitize($svc['label']) ?><?= $svc['price'] > 0 ? ' — PHP ' . number_format($svc['price'], 2) : '' ?></option>
                    <?php endforeach; ?>
                </select>
            </label></div>
            </div>
            <button class="button button-secondary" type="button" id="addBookingPetBtn" onclick="addBookingPetField()">+ Add Pet</button>
            <p id="bookingDurationHint" class="pill-muted" style="margin:0;" aria-live="polite">Select a service and pet to see the estimated duration.</p>
            <div id="preferredVeterinarianField" <?= is_grooming_service((string) ($_GET['service'] ?? '')) ? 'hidden' : '' ?>>
            <label>
                Preferred Veterinarian
                <select name="veterinarian_id" id="bookVeterinarianSelect" onchange="refreshCalendarAvailability()">
                    <option value="">No preference</option>
                    <?php foreach ($veterinarians as $veterinarian): ?>
                        <option value="<?= (int) $veterinarian['id'] ?>" <?= !(bool) $veterinarian['is_available_for_booking'] ? 'disabled' : '' ?>><?= sanitize($veterinarian['name']) ?><?= !(bool) $veterinarian['is_available_for_booking'] ? ' (Out)' : '' ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            </div>
            <div class="form-row">
                <label>
                    Date
                    <input type="date" name="appointment_date" id="modalBookDate"
                           min="<?= date('Y-m-d') ?>" max="<?= date('Y') ?>-12-31"
                           required title="Please select an appointment date."
                           readonly tabindex="-1" aria-readonly="true" style="pointer-events:none;"
                           onkeydown="return false" onpaste="return false">
                </label>
                <label>
                    Time
                    <input type="time" name="appointment_time" id="modalBookTime" min="08:00" max="16:00" required title="Choose an available time from the calendar." readonly tabindex="-1" aria-readonly="true" style="pointer-events:none;" onkeydown="return false" onpaste="return false">
                </label>
            </div>
            <p id="bookingSlotNotice" role="alert" style="display:none;margin:-6px 0 0;color:#b42318;font-size:0.88rem;">Choose an available date and time from the calendar before booking services.</p>
            <?php if (trim((string) ($user['phone'] ?? '')) === ''): ?>
                <label>
                    Phone number
                    <input type="tel" name="phone" inputmode="numeric" pattern="09[0-9]{9}" minlength="11" maxlength="11" title="Enter 11 digits starting with 09" oninput="constrainPhoneNumber(this)" placeholder="09XXXXXXXXX" required>
                </label>
            <?php endif; ?>
            <label>
               Pet Medical History <span class="pill-muted" style="font-size:0.75rem;font-weight:400;">Optional — PDF, JPG, PNG (max 5MB)</span>
                <input type="file" name="medical_history" accept=".pdf,.jpg,.jpeg,.png">
            </label>

            <label>
               Notes <span class="pill-muted" style="font-size:0.75rem;font-weight:400;">Optional</span>
                    <textarea name="notes" rows="3" placeholder="Special instructions or concerns"></textarea>
            </label>

            <!-- Service Agreement -->
            <div id="serviceAgreementBlock" style="display:none;" class="service-agreement-wrapper">
                <div class="service-agreement-box">
                    <p class="service-agreement-title">Service Agreement</p>
                    <p class="service-agreement-text" id="serviceAgreementText"></p>
                </div>
                <div class="service-agreement-check">
                    <input type="checkbox" id="agreeCheckbox" onchange="toggleConfirmBtn()">
                    <span>I have read and agree to the terms above</span>
                </div>
            </div>

            <button class="button" type="submit" id="bookConfirmBtn">Confirm Booking</button>
        </form>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>
<?php if (in_array($user['role'], ['admin', 'owner', 'veterinarian', 'staff'], true)): ?>
<div class="modal-overlay" id="walkinOverlay" onclick="if(event.target===this)this.classList.remove('modal-open')">
    <div class="modal-card">
        <div class="modal-header">
            <div>
                <p class="eyebrow" style="margin:0 0 2px;">New Walk-In</p>
                <h2 style="margin:0;">Walk-In Appointment</h2>
            </div>
            <button class="modal-close" onclick="document.getElementById('walkinOverlay').classList.remove('modal-open')">&times;</button>
        </div>
        <form class="stack-form" method="post" id="walkinForm">
            <input type="hidden" name="walkin_appointment" value="1">
            <label>
                Client
                <div style="position:relative;">
                    <input type="text" id="walkinClientInput" name="client_name_input" maxlength="30"
                           placeholder="Type client name…" autocomplete="off"
                           oninput="searchWalkinClients(this.value)"
                           onblur="setTimeout(hideClientSugg,150)"
                           style="width:100%;box-sizing:border-box;">
                    <input type="hidden" name="client_id" id="walkinClientId">
                    <div id="walkinClientSugg" style="display:none;position:absolute;top:100%;left:0;right:0;background:#fff;border:1.5px solid #ead9c2;border-radius:10px;box-shadow:0 6px 24px rgba(46,36,29,0.13);z-index:9999;max-height:200px;overflow-y:auto;margin-top:2px;"></div>
                </div>
            </label>
            <div id="walkinBookingRows" style="display:grid;gap:14px;">
                <div class="walkin-booking-row" style="padding:14px;border:1px solid #ead9c2;border-radius:14px;display:grid;gap:10px;">
                    <div class="form-row">
                        <label style="flex:1;">Pet
                            <div style="position:relative;">
                                <input type="text" id="walkinPetInput" name="walkin_pet_names[]" maxlength="30" placeholder="Type pet name…" autocomplete="off" oninput="searchWalkinPets(this.value)" onfocus="searchWalkinPets(this.value)" onblur="setTimeout(hidePetSugg,150)" style="width:100%;box-sizing:border-box;">
                                <input type="hidden" name="walkin_pet_ids[]" id="walkinPetId">
                                <div id="walkinPetSugg" style="display:none;position:absolute;top:100%;left:0;right:0;background:#fff;border:1.5px solid #ead9c2;border-radius:10px;box-shadow:0 6px 24px rgba(46,36,29,0.13);z-index:9999;max-height:200px;overflow-y:auto;margin-top:2px;"></div>
                            </div>
                        </label>
                        <label style="flex:1;">Service
                            <select name="walkin_service_keys[]" required>
                                <option value="">Select a service</option>
                                <?php foreach ($allServices as $key => $svc): ?>
                                    <option value="<?= sanitize($key) ?>"><?= sanitize($svc['label']) ?><?= $svc['price'] > 0 ? ' — PHP ' . number_format($svc['price'], 2) : '' ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                    </div>
                    <div class="form-row walkin-pet-meta">
                        <label style="flex:1;">Pet Type
                            <select name="walkin_pet_types[]" id="walkinPetType" onchange="populateWalkinBreeds(true); toggleWalkinOtherFields()" style="width:100%;box-sizing:border-box;">
                                <option value="">Select type</option><option value="Dog">Dog</option><option value="Cat">Cat</option><option value="Rabbit">Rabbit</option><option value="Bird">Bird</option><option value="Other">Other</option>
                            </select>
                            <input type="text" name="walkin_pet_type_others[]" id="walkinPetTypeOther" maxlength="60" placeholder="Enter pet type" style="display:none;width:100%;box-sizing:border-box;margin-top:6px;">
                        </label>
                        <label style="flex:1;">Breed
                            <select name="walkin_pet_breeds[]" id="walkinPetBreed" disabled onchange="toggleWalkinOtherFields()" style="width:100%;box-sizing:border-box;"><option value="">Select breed</option></select>
                            <input type="text" name="walkin_pet_breed_others[]" id="walkinPetBreedOther" maxlength="60" placeholder="Enter breed" style="display:none;width:100%;box-sizing:border-box;margin-top:6px;">
                        </label>
                    </div>
                </div>
            </div>
            <button class="button button-secondary" type="button" id="addWalkinPetBtn" onclick="addWalkinBookingRow()">+ Add Pet and Service</button>
            <label>Preferred Veterinarian
                <select name="veterinarian_id" id="walkinVeterinarianSelect">
                    <option value="">No preference</option>
                    <?php foreach ($veterinarians as $veterinarian): ?>
                        <option value="<?= (int) $veterinarian['id'] ?>" <?= !(bool) $veterinarian['is_available_for_booking'] ? 'disabled' : '' ?>><?= sanitize($veterinarian['name']) ?><?= !(bool) $veterinarian['is_available_for_booking'] ? ' (Out)' : '' ?></option>
                    <?php endforeach; ?>
                </select>
            </label>            <div class="form-row">
                <label>
                    Date
                    <input type="date" name="appointment_date" id="walkinDate"
                           value="<?= date('Y-m-d') ?>" min="<?= date('Y-m-d') ?>" max="<?= date('Y') ?>-12-31"
                           required onchange="enforceTimeMin('walkinDate','walkinTime')">
                </label>
                <label>
                    Time
                    <input type="time" name="appointment_time" id="walkinTime"
                           value="<?= date('H:i') ?>" min="08:00" max="16:00" required>
                </label>
            </div>
            <label>
                Email
                <input type="email" name="client_email" id="walkinClientEmail"
                       placeholder="client@gmail.com" autocomplete="off" required
                       style="width:100%;box-sizing:border-box;">
            </label>
            <label>
                Phone Number
                <input type="tel" name="client_phone" id="walkinClientPhone"
                       placeholder="09XXXXXXXXX" inputmode="numeric" pattern="09[0-9]{9}"
                       minlength="11" maxlength="11" title="Enter 11 digits starting with 09"
                       oninput="this.value=this.value.replace(/[^0-9]/g,'').slice(0,11)"
                       style="width:100%;box-sizing:border-box;">
            </label>
            <label>
                Notes
                <textarea name="notes" rows="3" placeholder="Special instructions or concerns"></textarea>
            </label>
            <button class="button" type="submit">Create Walk-In</button>
        </form>
    </div>
</div>
<script>
function enforceTimeMin(dateId, timeId) {
    const dateEl = document.getElementById(dateId);
    const timeEl = document.getElementById(timeId);
    const now = new Date();
    const today = [now.getFullYear(), String(now.getMonth() + 1).padStart(2, '0'), String(now.getDate()).padStart(2, '0')].join('-');
    timeEl.min = '08:00';
    timeEl.max = '16:00';
    if (dateEl.value === today) {
        const currentTime = String(now.getHours()).padStart(2, '0') + ':' + String(now.getMinutes()).padStart(2, '0');
        if (currentTime > '08:00' && currentTime < '16:00') timeEl.min = currentTime;
    }
}
function openWalkinModal() {
    const overlay = document.getElementById('walkinOverlay');
    const dateEl = document.getElementById('walkinDate');
    const timeEl = document.getElementById('walkinTime');
    if (dateEl && timeEl) {
        const now = new Date();
        const today = [now.getFullYear(), String(now.getMonth() + 1).padStart(2, '0'), String(now.getDate()).padStart(2, '0')].join('-');
        dateEl.value = today;
        const currentTime = String(now.getHours()).padStart(2, '0') + ':' + String(now.getMinutes()).padStart(2, '0');
        timeEl.value = currentTime < '08:00' ? '08:00' : (currentTime > '16:00' ? '16:00' : currentTime);
        enforceTimeMin('walkinDate', 'walkinTime');
    }
    if (overlay) overlay.classList.add('modal-open');
}
document.addEventListener('DOMContentLoaded', () => {
    enforceTimeMin('walkinDate', 'walkinTime');
    if (document.getElementById('modalBookDate')) enforceTimeMin('modalBookDate', 'modalBookTime');
    if (new URLSearchParams(window.location.search).get('walkin') === '1') openWalkinModal();
});

function addWalkinBookingRow() {
    const container = document.getElementById('walkinBookingRows');
    const rows = container.querySelectorAll('.walkin-booking-row');
    if (rows.length >= 3) return;
    const row = rows[0].cloneNode(true);
    row.querySelectorAll('div[style*="max-height:200px"]').forEach(el => el.remove());
    row.querySelectorAll('[id]').forEach(el => el.removeAttribute('id'));
    row.querySelectorAll('[oninput],[onfocus],[onblur],[onchange]').forEach(el => {
        el.removeAttribute('oninput'); el.removeAttribute('onfocus'); el.removeAttribute('onblur'); el.removeAttribute('onchange');
    });
    row.querySelectorAll('input').forEach(input => input.value = '');
    row.querySelectorAll('select').forEach(select => select.selectedIndex = 0);
    const breedSelect = row.querySelector('select[name="walkin_pet_breeds[]"]');
    breedSelect.disabled = true;
    const petInput = row.querySelector('input[name="walkin_pet_names[]"]');
    petInput.placeholder = 'Type pet name';
    const petId = row.querySelector('input[name="walkin_pet_ids[]"]');
    if (petId) petId.value = '';
    row.querySelector('select[name="walkin_pet_types[]"]').addEventListener('change', event => {
        const type = event.currentTarget.value;
        const breed = row.querySelector('select[name="walkin_pet_breeds[]"]');
        breed.innerHTML = '<option value="">Select breed</option>';
        (walkinBreedsByType[type] || []).forEach(name => breed.add(new Option(name, name)));
        breed.disabled = !type;
        row.querySelector('input[name="walkin_pet_type_others[]"]').style.display = type === 'Other' ? 'block' : 'none';
    });
    row.querySelector('select[name="walkin_pet_breeds[]"]').addEventListener('change', event => {
        row.querySelector('input[name="walkin_pet_breed_others[]"]').style.display = event.currentTarget.value === 'Other' ? 'block' : 'none';
    });
    const remove = document.createElement('button');
    remove.type = 'button';
    remove.className = 'button button-secondary';
    remove.textContent = 'Remove this pet';
    remove.addEventListener('click', () => {
        row.remove();
        document.getElementById('addWalkinPetBtn').hidden = false;
    });
    row.appendChild(remove);
    container.appendChild(row);
    document.getElementById('addWalkinPetBtn').hidden = container.querySelectorAll('.walkin-booking-row').length >= 3;
}

const walkinClientsData = <?= json_encode(array_values($walkinClients), JSON_HEX_TAG) ?>;
const walkinPetsMap     = <?= json_encode($walkinPetsMap, JSON_HEX_TAG) ?>;
let walkinActiveClientId = null;

/* ── Autocomplete helpers ── */
function acItem(label, onSelect) {
    const d = document.createElement('div');
    d.textContent = label;
    d.style.cssText = 'padding:9px 14px;cursor:pointer;font-size:0.9rem;border-bottom:1px solid #f5ede0;';
    d.onmouseenter = () => d.style.background = '#fdf6ec';
    d.onmouseleave = () => d.style.background = '';
    d.onmousedown  = onSelect;
    return d;
}

/* ── Client autocomplete ── */
function searchWalkinClients(q) {
    const box  = document.getElementById('walkinClientSugg');
    document.getElementById('walkinClientId').value = '';
    const emailEl = document.getElementById('walkinClientEmail');
    if (emailEl) emailEl.value = '';
    const phoneEl = document.getElementById('walkinClientPhone');
    if (phoneEl) phoneEl.value = '';
    walkinActiveClientId = null;
    resetPetField();
    if (!q.trim()) { box.style.display = 'none'; return; }
    const hits = walkinClientsData.filter(c => c.name.toLowerCase().includes(q.toLowerCase()));
    if (!hits.length) { box.style.display = 'none'; return; }
    box.innerHTML = '';
    hits.forEach(c => box.appendChild(acItem(
        c.name + (c.email && !c.email.includes('@walkin.local') ? '  ·  ' + c.email : ''),
        () => selectWalkinClient(c.id, c.name, false, c.email, c.phone)
    )));
    box.style.display = 'block';
}
function selectWalkinClient(id, name, keepPet = false, email = '', phone = '') {
    document.getElementById('walkinClientInput').value = name;
    document.getElementById('walkinClientId').value    = id;
    document.getElementById('walkinClientSugg').style.display = 'none';
    walkinActiveClientId = id;
    /* Auto-fill email for registered clients */
    const emailEl = document.getElementById('walkinClientEmail');
    if (emailEl && email) emailEl.value = email;
    const phoneEl = document.getElementById('walkinClientPhone');
    if (phoneEl) phoneEl.value = phone || '';
    if (!keepPet) {
        document.getElementById('walkinPetInput').value = '';
        document.getElementById('walkinPetId').value   = '';
        resetPetField();
    }
}
function hideClientSugg() { document.getElementById('walkinClientSugg').style.display = 'none'; }

/* ── Pet autocomplete ── */
function searchWalkinPets(q) {
    const box = document.getElementById('walkinPetSugg');
    /* Build candidate list: client's pets if one is selected, else all pets */
    let allPets;
    if (walkinActiveClientId) {
        allPets = walkinPetsMap[walkinActiveClientId]
               || walkinPetsMap[String(walkinActiveClientId)]
               || [];
    } else {
        allPets = Object.values(walkinPetsMap).flat();
    }
    const hits = q.trim()
        ? allPets.filter(p => p.name.toLowerCase().includes(q.toLowerCase()))
        : allPets;
    box.innerHTML = '';
    if (!hits.length) {
        const empty = document.createElement('div');
        empty.textContent = q.trim() ? 'No matching pets found.' : 'No pets registered yet.';
        empty.style.cssText = 'padding:9px 14px;font-size:0.88rem;color:#9c8775;';
        box.appendChild(empty);
        box.style.display = 'block';
        return;
    }
    hits.forEach(p => {
        let lbl = p.name + (p.pet_type ? ' — ' + p.pet_type : '') + (p.age ? ' • ' + p.age + ' ' + (p.age_unit || 'years') : '');
        /* Show owner name when searching across all clients */
        if (!walkinActiveClientId) {
            const owner = walkinClientsData.find(c => String(c.id) === String(p.user_id));
            if (owner) lbl += '  ·  ' + owner.name;
        }
        box.appendChild(acItem(lbl, () => selectWalkinPet(p.id, p.name, p.user_id, p.pet_type, p.breed)));
    });
    box.style.display = 'block';
}
function selectWalkinPet(id, name, ownerId, petType, breed) {
    document.getElementById('walkinPetInput').value = name;
    document.getElementById('walkinPetId').value    = id;
    document.getElementById('walkinPetSugg').style.display = 'none';
    /* Auto-fill Pet Type and Breed from the registered pet record */
    const typeEl  = document.getElementById('walkinPetType');
    const breedEl = document.getElementById('walkinPetBreed');
    document.getElementById('walkinPetTypeOther').value = '';
    document.getElementById('walkinPetBreedOther').value = '';
    if (typeEl && petType && petType !== 'Unknown') {
        ensureWalkinSelectOption(typeEl, petType);
        typeEl.value = petType;
        populateWalkinBreeds(false);
    }
    if (breedEl && breed) {
        ensureWalkinSelectOption(breedEl, breed);
        breedEl.value = breed;
    }
    /* Auto-fill client from the pet's owner if not already selected */
    if (!walkinActiveClientId && ownerId) {
        const owner = walkinClientsData.find(c => String(c.id) === String(ownerId));
        if (owner) selectWalkinClient(owner.id, owner.name, true, owner.email, owner.phone);
    }
}
function hidePetSugg() { document.getElementById('walkinPetSugg').style.display = 'none'; }
function resetPetField() {
    document.getElementById('walkinPetInput').value = '';
    document.getElementById('walkinPetId').value    = '';
    document.getElementById('walkinPetSugg').style.display = 'none';
    const typeEl  = document.getElementById('walkinPetType');
    const breedEl = document.getElementById('walkinPetBreed');
    if (typeEl) typeEl.value = '';
    if (breedEl) {
        breedEl.innerHTML = '<option value="">Select breed</option>';
        breedEl.disabled = true;
    }
    const typeOther = document.getElementById('walkinPetTypeOther');
    const breedOther = document.getElementById('walkinPetBreedOther');
    if (typeOther) { typeOther.value = ''; typeOther.style.display = 'none'; }
    if (breedOther) { breedOther.value = ''; breedOther.style.display = 'none'; }
}

const walkinBreedsByType = {
    Dog: ['Aspin', 'Shih Tzu', 'Labrador Retriever', 'Poodle', 'Golden Retriever', 'German Shepherd', 'Beagle', 'Chihuahua', 'Pomeranian', 'Bulldog', 'Mixed Breed', 'Other'],
    Cat: ['Persian', 'Siamese', 'Domestic Shorthair', 'Domestic Longhair', 'Maine Coon', 'Bengal', 'Ragdoll', 'Mixed Breed', 'Other'],
    Rabbit: ['Holland Lop', 'Lionhead', 'Netherland Dwarf', 'Flemish Giant', 'Rex', 'Mixed Breed', 'Other'],
    Bird: ['Lovebird', 'Budgerigar', 'Cockatiel', 'African Grey', 'Canary', 'Other'],
    Other: ['Mixed Breed', 'Other'],
};
function ensureWalkinSelectOption(select, value) {
    if (![...select.options].some(option => option.value === value)) {
        select.add(new Option(value, value));
    }
}
function populateWalkinBreeds(clearSelection = false) {
    const typeEl = document.getElementById('walkinPetType');
    const breedEl = document.getElementById('walkinPetBreed');
    if (!typeEl || !breedEl) return;
    const previousValue = clearSelection ? '' : breedEl.value;
    const breeds = walkinBreedsByType[typeEl.value] || [];
    breedEl.innerHTML = '<option value="">Select breed</option>';
    breeds.forEach(breed => breedEl.add(new Option(breed, breed)));
    breedEl.disabled = !typeEl.value;
    if (previousValue) {
        ensureWalkinSelectOption(breedEl, previousValue);
        breedEl.value = previousValue;
    }
    toggleWalkinOtherFields();
}
function toggleWalkinOtherFields() {
    const typeEl = document.getElementById('walkinPetType');
    const breedEl = document.getElementById('walkinPetBreed');
    const typeOther = document.getElementById('walkinPetTypeOther');
    const breedOther = document.getElementById('walkinPetBreedOther');
    if (typeOther) typeOther.style.display = typeEl?.value === 'Other' ? 'block' : 'none';
    if (breedOther) breedOther.style.display = breedEl?.value === 'Other' ? 'block' : 'none';
}

/* ── Form submit guard ── */
document.addEventListener('DOMContentLoaded', () => {
    const wForm = document.getElementById('walkinForm');
    if (wForm) {
        wForm.addEventListener('submit', function(e) {
            if (!document.getElementById('walkinClientInput').value.trim()) {
                e.preventDefault();
                document.getElementById('walkinClientInput').focus();
                document.getElementById('walkinClientInput').style.outline = '2px solid #b91c1c';
                return;
            }
            const walkinRows = [...document.querySelectorAll('#walkinBookingRows .walkin-booking-row')];
            const incompleteRow = walkinRows.find(row => !row.querySelector('input[name="walkin_pet_names[]"]').value.trim()
                || !row.querySelector('select[name="walkin_service_keys[]"]').value);
            if (incompleteRow) {
                e.preventDefault();
                const petInput = incompleteRow.querySelector('input[name="walkin_pet_names[]"]');
                petInput.focus();
                petInput.style.outline = '2px solid #b91c1c';
                return;
            }
        });
        /* Clear red outline on input */
        ['walkinClientInput','walkinPetInput'].forEach(id => {
            const el = document.getElementById(id);
            if (el) el.addEventListener('input', () => el.style.outline = '');
        });
    }
});
</script>
<?php endif; ?>
<?php require_once __DIR__ . '/includes/footer.php'; ?>