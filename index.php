<?php
header('Content-Type: text/html; charset=UTF-8');

$errors = [];

if ($_SERVER['REQUEST_METHOD'] == 'POST') {

    $fio       = trim($_POST['fio'] ?? '');
    $phone     = trim($_POST['phone'] ?? '');
    $email     = trim($_POST['email'] ?? '');
    $birthdate = trim($_POST['birthdate'] ?? '');
    $gender    = $_POST['gender'] ?? '';
    $languages = $_POST['languages'] ?? [];
    $bio       = trim($_POST['bio'] ?? '');
    $contract  = isset($_POST['contract']) ? 1 : 0;

    // Валидация регулярками
    if (empty($fio)) {
        $errors['fio'] = 'ФИО обязательно для заполнения';
    } elseif (strlen($fio) > 150) {
        $errors['fio'] = 'ФИО не должно превышать 150 символов';
    } elseif (!preg_match('/^[a-zA-Zа-яА-ЯёЁ\s\-]+$/u', $fio)) {
        $errors['fio'] = 'ФИО может содержать только буквы, пробелы и дефис';
    }

    if (empty($phone)) {
        $errors['phone'] = 'Телефон обязателен для заполнения';
    } elseif (!preg_match('/^[\d\s\+\(\)\-]{5,20}$/', $phone)) {
        $errors['phone'] = 'Телефон: только цифры, +, -, пробелы и скобки (5-20 символов)';
    }

    if (empty($email)) {
        $errors['email'] = 'Email обязателен для заполнения';
    } elseif (!preg_match('/^[a-zA-Z0-9._%+\-]+@[a-zA-Z0-9.\-]+\.[a-zA-Z]{2,}$/', $email)) {
        $errors['email'] = 'Email может содержать только латинские буквы, цифры, точку, дефис, подчёркивание и @';
    }

    if (empty($birthdate)) {
        $errors['birthdate'] = 'Дата рождения обязательна';
    } elseif (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $birthdate)) {
        $errors['birthdate'] = 'Неверный формат даты';
    } elseif (strtotime($birthdate) > time()) {
        $errors['birthdate'] = 'Дата рождения не может быть в будущем';
    }

    if (empty($gender)) {
        $errors['gender'] = 'Выберите пол';
    } elseif (!in_array($gender, ['male', 'female'])) {
        $errors['gender'] = 'Недопустимое значение пола';
    }

    if (empty($languages)) {
        $errors['languages'] = 'Выберите хотя бы один язык программирования';
    } else {
        $validLangIds = array_map('strval', range(1, 12));
        foreach ($languages as $lang) {
            if (!in_array($lang, $validLangIds)) {
                $errors['languages'] = 'Выбран недопустимый язык программирования';
                break;
            }
        }
    }

    if (!$contract) {
        $errors['contract'] = 'Необходимо подтвердить ознакомление с контрактом';
    }

    // Собираем введённые данные
    $formData = [
        'fio'       => $fio,
        'phone'     => $phone,
        'email'     => $email,
        'birthdate' => $birthdate,
        'gender'    => $gender,
        'languages' => $languages,
        'bio'       => $bio,
        'contract'  => $contract,
    ];

    if (!empty($errors)) {
        // Сохраняем ошибки и данные в Cookies до конца сессии (0 = сессионная кука)
        setcookie('form_errors', json_encode($errors), 0, '/');
        setcookie('form_data',   json_encode($formData), 0, '/');
        header('Location: index.php');
        exit();
    }

    // Всё ок — сохраняем в БД
    try {
        require_once __DIR__ . '/config.php';

        $db = new PDO(
            'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8',
            DB_USER,
            DB_PASS,
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
        );

        $db->beginTransaction();

        $stmt = $db->prepare("
            INSERT INTO application (fio, phone, email, birthdate, gender, biography, contract)
            VALUES (?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([$fio, $phone, $email, $birthdate, $gender, $bio, $contract]);
        $app_id = $db->lastInsertId();

        $stmt = $db->prepare("
            INSERT INTO application_languages (application_id, language_id)
            VALUES (?, ?)
        ");
        foreach ($languages as $lang) {
            $stmt->execute([$app_id, $lang]);
        }

        $db->commit();

        // Сохраняем данные в Cookies на 1 год
        $year = time() + 365 * 24 * 60 * 60;
        setcookie('form_data', json_encode($formData), $year, '/');

        header('Location: index.php?save=1');
        exit();

    } catch (PDOException $e) {
        if ($db->inTransaction()) $db->rollBack();
        die('Ошибка БД: ' . htmlspecialchars($e->getMessage()));
    }
}

// GET — читаем Cookies
$errors   = [];
$formData = [];

if (!empty($_COOKIE['form_errors'])) {
    $errors = json_decode($_COOKIE['form_errors'], true) ?? [];
    // Удаляем куку с ошибками
    setcookie('form_errors', '', time() - 1, '/');
}

if (!empty($_COOKIE['form_data'])) {
    $formData = json_decode($_COOKIE['form_data'], true) ?? [];
}

// Хелпер — получить значение поля
function fd($key, $formData) {
    return isset($formData[$key]) ? htmlspecialchars($formData[$key]) : '';
}

?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>Анкета</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>

<?php if (!empty($_GET['save'])): ?>
    <div class="success-message">Данные успешно сохранены</div>
<?php endif; ?>

<?php if (!empty($errors)): ?>
    <div class="errors">
        <?php foreach ($errors as $error): ?>
            <div class="error-message">⚠️ <?= htmlspecialchars($error) ?></div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php include('form.php'); ?>

</body>
</html>
