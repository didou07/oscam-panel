<?php
declare(strict_types=1);

test('rules: usernames and passwords', function (): void {
    same('abc', V::clientUser(' abc '));
    refused('Client username', fn() => V::clientUser('ab'));
    refused('Client password', fn() => V::clientPassword('has space'));
    refused('Password', fn() => V::staffPassword('short1', 'x'));
    refused('Password', fn() => V::staffPassword('onlyletters', 'x'));
    V::staffPassword('letters-and-1', 'x');
});

test('rules: groups, numbers, dates, addresses', function (): void {
    same([1, 2, 9], V::groups('9, 2,1 2'));
    refused('Groups', fn() => V::groups('65'));
    same(5, V::int('5', 1, 9, 'Port'));
    refused('must be a number', fn() => V::int('10', 1, 9, 'Port'));
    same('', V::expiry(''));
    refused('past', fn() => V::expiry('2000-01-01'));
    refused('Invalid expiry', fn() => V::expiry('2030-02-30'));
    refused('Allowed IPs', fn() => V::ipList('1.2.3'));
});

test('security: encryption is bound to its row', function (): void {
    $sec = new Security(base64_encode(str_repeat('k', 32)));
    $token = $sec->encrypt('secret', 'client:a');
    same('secret', $sec->decrypt($token, 'client:a'));
    try {
        $sec->decrypt($token, 'client:b');
        throw new Fail('decrypted with another context');
    } catch (RuntimeException) {
    }
});

test('security: a one-time code works once', function (): void {
    $secret = Security::totpSecret();
    $step = intdiv(time(), 30);
    $code = Security::totpCode($secret, $step);
    same($step, Security::totpMatch($secret, $code, 0));
    same(null, Security::totpMatch($secret, $code, $step));
});

test('dates: adding months keeps the month end', function (): void {
    same('2027-02-28', Billing::addMonths('2027-01-31', 1));
    same('2028-02-29', Billing::addMonths('2028-01-31', 1));
    same('2027-04-15', Billing::addMonths('2027-01-15', 3));
});
