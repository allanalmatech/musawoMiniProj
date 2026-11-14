<?php
/**
 * Musawo - create a Super Admin account.
 *
 *   php cli/create_super_admin.php
 *   php cli/create_super_admin.php --name="Jane Doe" --email=jane@example.com --phone=+256772000000 --password='S3cret-pass'
 *
 * Without options the script asks for each value.
 */
require dirname(__DIR__) . '/includes/bootstrap.php';
cli_only();

function ask(string $label, bool $hidden = false): string
{
    fwrite(STDOUT, $label . ': ');
    if ($hidden && DIRECTORY_SEPARATOR === '/' && function_exists('shell_exec')) {
        @shell_exec('stty -echo');
        $value = trim((string) fgets(STDIN));
        @shell_exec('stty echo');
        fwrite(STDOUT, PHP_EOL);
        return $value;
    }
    return trim((string) fgets(STDIN));
}

$input = [
    'full_name' => cli_option('name') ?: ask('Full name'),
    'email'     => cli_option('email') ?: ask('Email'),
    'phone'     => cli_option('phone') ?: ask('Phone (e.g. +256772000000)'),
    'password'  => cli_option('password') ?: ask('Password (min 8 characters, letters and numbers)', true),
];
[$clean, $errors] = validate($input, [
    'full_name' => 'required|string|min:3|max:150',
    'email'     => 'required|email|max:190',
    'phone'     => 'required|phone',
    'password'  => 'required|password',
]);
if (!$errors) {
    $errors = account_uniqueness_errors($clean['email'], $clean['phone']);
}
if ($errors) {
    foreach ($errors as $field => $message) {
        fwrite(STDERR, $field . ': ' . $message . PHP_EOL);
    }
    exit(1);
}
$userId = create_user($clean['full_name'], $clean['email'], $clean['phone'], $clean['password'], 'super_admin');
db_run('UPDATE users SET email_verified_at = NOW() WHERE id = ?', [$userId]);
audit_log('user.create', 'user', $userId, ['role' => 'super_admin', 'via' => 'cli'], $userId);
cli_out('Super Admin created: ' . $clean['email'] . ' (user id ' . $userId . '). Sign in at ' . full_url('/dashboard/login.php'));
