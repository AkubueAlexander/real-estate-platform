<?php

require_once __DIR__ . '/core/bootstrap.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}


Auth::requireRole(['agent', 'agency_owner']);

if (!Auth::check()) {
    header('Location: /login');
    exit;
}

$userId = $_SESSION['user_id'] ?? null;


$user = Auth::user();

$pdo = Database::connection();


/*
|--------------------------------------------------------------------------
| Handle Profile Update  ->  POST /settings/profile
|--------------------------------------------------------------------------
*/
if (isset($_POST['profileUpdate'])) {
    handleProfileUpdate($pdo, $user);
}

/*
|--------------------------------------------------------------------------
| Handle Password Update  ->  POST /settings/password
|--------------------------------------------------------------------------
*/
if (isset($_POST['updatePasssword'])) {
    handlePasswordUpdate($pdo, $user);
}

/**
 * Handle profile information + avatar update.
 */
function handleProfileUpdate(PDO $pdo, array $user): void
{
    $errors = [];

    // ---- CSRF check ----
    if (!isset($_POST['_token']) || !hash_equals($_SESSION['csrf_token'] ?? '', $_POST['_token'])) {
        $_SESSION['errors'] = ['_token' => 'Your session expired. Please try again.'];
        header('Location: /settings');
        exit;
    }

    $fullName = trim($_POST['full_name'] ?? '');
    $email    = trim($_POST['email'] ?? '');
    $phone    = trim($_POST['phone'] ?? '');
    $whatsapp = trim($_POST['whatsapp'] ?? '');

    // ---- Validation ----
    if ($fullName === '' || mb_strlen($fullName) > 150) {
        $errors['full_name'] = 'Please enter a valid full name.';
    }

    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 190) {
        $errors['email'] = 'Please enter a valid email address.';
    } else {
        $stmt = $pdo->prepare('SELECT id FROM users WHERE email = :email AND id != :id LIMIT 1');
        $stmt->execute(['email' => $email, 'id' => $user['id']]);
        if ($stmt->fetch()) {
            $errors['email'] = 'This email address is already in use.';
        }
    }

    if ($phone !== '' && mb_strlen($phone) > 20) {
        $errors['phone'] = 'Phone number is too long.';
    }

    if ($whatsapp !== '' && mb_strlen($whatsapp) > 20) {
        $errors['whatsapp'] = 'WhatsApp number is too long.';
    }

    // ---- Avatar upload ----
    $newPhotoFilename = null;

    if (!empty($_FILES['profile_photo']) && $_FILES['profile_photo']['error'] !== UPLOAD_ERR_NO_FILE) {
        $file = $_FILES['profile_photo'];

        if ($file['error'] !== UPLOAD_ERR_OK) {
            $errors['profile_photo'] = 'There was a problem uploading your photo.';
        } else {
            $allowedMimes = [
                'image/jpeg' => 'jpg',
                'image/png'  => 'png',
                'image/webp' => 'webp',
            ];

            $maxSizeBytes = 5 * 1024 * 1024; // 5MB
            $finfo        = finfo_open(FILEINFO_MIME_TYPE);
            $mimeType     = finfo_file($finfo, $file['tmp_name']);
            finfo_close($finfo);

            if (!isset($allowedMimes[$mimeType])) {
                $errors['profile_photo'] = 'Only JPG, PNG or WEBP images are allowed.';
            } elseif ($file['size'] > $maxSizeBytes) {
                $errors['profile_photo'] = 'Image must not exceed 2MB.';
            } else {
                $uploadDir = __DIR__ . '/uploads/profile-pictures';

                // Create the upload directory if it doesn't exist yet.
                if (!is_dir($uploadDir)) {
                    if (!mkdir($uploadDir, 0755, true) && !is_dir($uploadDir)) {
                        $errors['profile_photo'] = 'Could not prepare upload directory. Please try again.';
                    }
                }

                if (!isset($errors['profile_photo'])) {
                    $extension    = $allowedMimes[$mimeType];
                    $newPhotoFilename = sprintf('user-%d-%s.%s', $user['id'], bin2hex(random_bytes(8)), $extension);
                    $destination  = $uploadDir . '/' . $newPhotoFilename;

                    if (!move_uploaded_file($file['tmp_name'], $destination)) {
                        $errors['profile_photo'] = 'Failed to save the uploaded photo. Please try again.';
                        $newPhotoFilename = null;
                    }
                }
            }
        }
    }

    // ---- Stop here if validation failed ----
    if (!empty($errors)) {
        // Clean up a newly uploaded file if validation failed elsewhere.
        if ($newPhotoFilename) {
            @unlink(__DIR__ . '/uploads/profile-pictures/' . $newPhotoFilename);
        }

        $_SESSION['errors'] = $errors;
        $_SESSION['oldd']   = [
            'full_name' => $fullName,
            'email'     => $email,
            'phone'     => $phone,
            'whatsapp'  => $whatsapp,
        ];
        header('Location: settings');
        exit;
    }

    // ---- Determine final email verification state ----
    $emailChanged   = strcasecmp($email, $user['email']) !== 0;
    $emailVerified  = $emailChanged ? 0 : $user['email_verified'];

    // ---- Build update query dynamically depending on whether a new photo was uploaded ----
    $params = [
        'full_name'      => $fullName,
        'email'          => $email,
        'phone'          => $phone !== '' ? $phone : null,
        'whatsapp'       => $whatsapp !== '' ? $whatsapp : null,
        'email_verified' => $emailVerified,
        'id'             => $user['id'],
    ];

    $sql = 'UPDATE users SET
                full_name = :full_name,
                email = :email,
                phone = :phone,
                whatsapp = :whatsapp,
                email_verified = :email_verified';

    if ($newPhotoFilename) {
        // Remove the previous avatar from disk if one exists.
        if (!empty($user['profile_photo'])) {
            $oldPath = __DIR__ . '/uploads/profile-pictures/' . $user['profile_photo'];
            if (is_file($oldPath)) {
                @unlink($oldPath);
            }
        }

        $sql .= ', profile_photo = :profile_photo';
        $params['profile_photo'] = $newPhotoFilename;
    }

    $sql .= ' WHERE id = :id';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    unset($_SESSION['oldd']);
    header('Location: settings?success=profile');
    exit;
}

/**
 * Handle password change.
 */
function handlePasswordUpdate(PDO $pdo, array $user): void
{
    $errors = [];

    // ---- CSRF check ----
    if (!isset($_POST['_token']) || !hash_equals($_SESSION['csrf_token'] ?? '', $_POST['_token'])) {
        $_SESSION['errors'] = ['_token' => 'Your session expired. Please try again.'];
        header('Location: settings');
        exit;
    }

    $currentPassword = $_POST['current_password'] ?? '';
    $newPassword     = $_POST['new_password'] ?? '';
    $confirmPassword = $_POST['new_password_confirmation'] ?? '';

    if ($currentPassword === '' || !password_verify($currentPassword, $user['password_hash'])) {
        $errors['current_password'] = 'Your current password is incorrect.';
    }

    if (mb_strlen($newPassword) < 8) {
        $errors['new_password'] = 'New password must be at least 8 characters long.';
    }

    if ($newPassword !== $confirmPassword) {
        $errors['new_password'] = 'Password confirmation does not match.';
    }

    if (!empty($errors)) {
        $_SESSION['errors'] = $errors;
        header('Location: settings');
        exit;
    }

    $newHash = password_hash($newPassword, PASSWORD_DEFAULT);

    $stmt = $pdo->prepare('UPDATE users SET password_hash = :password_hash WHERE id = :id');
    $stmt->execute([
        'password_hash' => $newHash,
        'id'             => $user['id'],
    ]);

    // Invalidate any "remember me" token so other sessions must re-authenticate.
    $stmt = $pdo->prepare('UPDATE users SET remember_token = NULL WHERE id = :id');
    $stmt->execute(['id' => $user['id']]);

    header('Location: settings?success=password');
    exit;
}

// ---- Flash data available to the view below ----
$success = $_GET['success'] ?? null;
$errors  = $_SESSION['errors'] ?? [];
unset($_SESSION['errors']);



function oldd($field, $user) {
    return htmlspecialchars($_SESSION['oldd'][$field] ?? $user[$field] ?? '', ENT_QUOTES);
}