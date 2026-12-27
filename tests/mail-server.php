<?php
/**
 * An imitated mail server for VisitorNewsTest: php mail-server.php <how it behaves> <file for the emails it takes>
 * It listens on this computer only, prints its port, and passes nothing on.
 * ok; slow: takes 3 seconds to answer an email; address: refuses the address; busy: "not now" for the address; login: refuses the
 * sign-in; content: refuses the email itself; content_busy: "not now" for the email; half: hangs up after the sender;
 * breaks: hangs up after the whole email; silent: never says anything; drip: says one more line every half second, without end.
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}
[, $how, $file] = $argv;
$server = stream_socket_server('tcp://127.0.0.1:0') ?: exit(1);
echo substr((string) strrchr((string) stream_socket_get_name($server, false), ':'), 1) . "\n";
while ($c = @stream_socket_accept($server, 120)) {
    $say = static fn (string $line) => @fwrite($c, $line . "\r\n");
    file_put_contents($file . '.calls', "call\n", FILE_APPEND);
    if ($how === 'silent') {
        sleep(4);
        fclose($c);
        continue;
    }
    if ($how === 'drip') {
        while ($say('220-wait')) {
            usleep(500000);
        }
        continue;
    }
    $say('220 ready');
    $login = 0;
    $to = '';
    while (($line = fgets($c)) !== false) {
        $line = rtrim($line);
        if ($login > 0) {
            $say(--$login === 1 ? '334 password' : ($how === 'login' ? '535 no' : '235 welcome'));
        } elseif (str_starts_with($line, 'EHLO')) {
            $say('250-hello');
            $say('250 AUTH LOGIN');
        } elseif ($line === 'AUTH LOGIN') {
            $login = 2;
            $say('334 name');
        } elseif (str_starts_with($line, 'MAIL')) {
            if ($how === 'half') {
                break;
            }
            $say('250 ok');
        } elseif (str_starts_with($line, 'RCPT')) {
            $to = trim(substr($line, 8), '<> ');
            $say(['address' => '550 nobody here', 'busy' => '450 later'][$how] ?? '250 ok');
        } elseif ($line === 'DATA') {
            $say('354 go on');
            $email = '';
            while (($line = fgets($c)) !== false && rtrim($line) !== '.') {
                $email .= $line;
            }
            if ($how === 'breaks') {
                break;
            }
            if ($how === 'slow') {
                sleep(3);
            }
            if (in_array($how, ['ok', 'slow'], true)) {
                file_put_contents($file, json_encode(['to' => $to, 'email' => $email]) . "\n", FILE_APPEND);
            }
            $say(['content' => '554 no', 'content_busy' => '451 later'][$how] ?? '250 taken');
        } elseif ($line === 'QUIT') {
            break;
        }
    }
    fclose($c);
}
