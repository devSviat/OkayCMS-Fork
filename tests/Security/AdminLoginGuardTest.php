<?php

namespace Security;

use Okay\Core\Managers;
use Okay\Core\Security\AdminLoginGuard;
use Okay\Core\Security\AttemptLimiter;
use Okay\Core\Security\ManagerLoginKey;
use Okay\Core\Security\PasswordHasher;
use PHPUnit\Framework\TestCase;

class AdminLoginGuardTest extends TestCase
{
    /** `openssl passwd -apr1 -salt 8qRm7Tz2 legacy-pass` */
    private const APR1_LEGACY_PASS = '$apr1$8qRm7Tz2$etS2K8gZXdeJnQib2fy0B0';

    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/okay-login-guard-' . bin2hex(random_bytes(6));
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir . '/*') ?: [] as $file) {
            @unlink($file);
        }
        @rmdir($this->dir);
    }

    /** Перебір одного логіна з однієї адреси зупиняється, і відмова не рахує нових спроб. */
    public function testOneLoginFromOneAddressIsLimited(): void
    {
        $guard = $this->guard();
        for ($i = 0; $i < AdminLoginGuard::LOGIN_ATTEMPTS; $i++) {
            $this->assertTrue($guard->allowPasswordAttempt('admin', '203.0.113.7'));
        }

        $this->assertFalse($guard->allowPasswordAttempt('admin', '203.0.113.7'));
        $this->assertFalse($guard->allowPasswordAttempt('ADMIN ', '203.0.113.7'), 'регістр і пробіли — той самий логін');
    }

    /**
     * Головне: чужа адреса не блокує справжнього менеджера. Раніше десять
     * хибних паролів з будь-якого місця закривали вхід на день.
     */
    public function testAttackerDoesNotLockOutTheManagerFromAnotherAddress(): void
    {
        $guard = $this->guard();
        for ($i = 0; $i < AdminLoginGuard::LOGIN_ATTEMPTS + 3; $i++) {
            $guard->allowPasswordAttempt('admin', '198.51.100.9');
        }

        $this->assertTrue($guard->allowPasswordAttempt('admin', '203.0.113.7'));
    }

    /** Перебір багатьох логінів з однієї адреси впирається в ліміт адреси. */
    public function testManyLoginsFromOneAddressHitTheAddressLimit(): void
    {
        $guard = $this->guard();
        for ($i = 0; $i < AdminLoginGuard::IP_ATTEMPTS; $i++) {
            $this->assertTrue($guard->allowPasswordAttempt('user' . $i, '198.51.100.9'));
        }

        $this->assertFalse($guard->allowPasswordAttempt('another', '198.51.100.9'));
        $this->assertTrue($guard->allowPasswordAttempt('another', '203.0.113.7'));
    }

    public function testIpv6NetworkIsOneSource(): void
    {
        $guard = $this->guard();
        for ($i = 0; $i < AdminLoginGuard::LOGIN_ATTEMPTS; $i++) {
            $guard->allowPasswordAttempt('admin', '2001:db8:1:2::' . dechex($i + 1));
        }

        $this->assertFalse($guard->allowPasswordAttempt('admin', '2001:db8:1:2::ffff'));
    }

    /**
     * Успіх обнуляє лічильник облікового запису й повертає адресі одну спробу,
     * але не обнуляє адресу: інакше свій обліковий запис давав би нескінченний
     * перебір чужих.
     */
    public function testSuccessResetsTheAccountAndRefundsOneAddressAttempt(): void
    {
        $guard = $this->guard();
        for ($i = 0; $i < AdminLoginGuard::LOGIN_ATTEMPTS; $i++) {
            $guard->allowPasswordAttempt('admin', '203.0.113.7');
        }
        $guard->passwordSucceeded('admin', '203.0.113.7');
        $this->assertTrue($guard->allowPasswordAttempt('admin', '203.0.113.7'));

        $ipFile = $this->dir . '/' . hash('sha256', 'admin_login_ip:203.0.113.7') . '.json';
        $this->assertCount(AdminLoginGuard::LOGIN_ATTEMPTS, json_decode((string)file_get_contents($ipFile), true));
    }

    /** Офіс за одним NAT: самі лише успішні входи ліміт адреси не вичерпують. */
    public function testSuccessfulLoginsDoNotUseUpTheAddressLimit(): void
    {
        $guard = $this->guard();
        for ($i = 0; $i < AdminLoginGuard::IP_ATTEMPTS * 2; $i++) {
            $this->assertTrue($guard->allowPasswordAttempt('m' . $i, '203.0.113.7'));
            $guard->passwordSucceeded('m' . $i, '203.0.113.7');
        }
    }

    /**
     * Ключ облікового запису рахує база (ManagerLoginKey), тож написання, яке
     * вона вважає тим самим логіном, ділить лічильник — і для існуючого, і для
     * вигаданого логіна однаково.
     */
    public function testAccountLimitFollowsWhatTheDatabaseConsidersOneLogin(): void
    {
        $guard = $this->guard();
        for ($i = 0; $i < AdminLoginGuard::LOGIN_ATTEMPTS; $i++) {
            $guard->allowPasswordAttempt('zzsecargon', '203.0.113.7');
        }

        $this->assertFalse($guard->allowPasswordAttempt('ZZSÉCARGON  ', '203.0.113.7'));
        $this->assertTrue($guard->allowPasswordAttempt(' zzsecargon', '203.0.113.7'), 'пробіл на початку база розрізняє');
    }

    public function testRecoveryEmailsAreLimitedPerAddress(): void
    {
        $guard = $this->guard();
        for ($i = 0; $i < AdminLoginGuard::RECOVERY_EMAILS; $i++) {
            $this->assertTrue($guard->allowRecoveryEmail('198.51.100.9'));
        }

        $this->assertFalse($guard->allowRecoveryEmail('198.51.100.9'));
        $this->assertTrue($guard->allowRecoveryEmail('203.0.113.7'));
    }

    public function testRecoveryEmailsAreLimitedPerRecipientFromAnyAddress(): void
    {
        $guard = $this->guard();
        for ($i = 0; $i < AdminLoginGuard::RECOVERY_EMAILS_PER_RECIPIENT; $i++) {
            $this->assertTrue($guard->allowRecoveryEmailTo('Victim@Example.com'));
        }

        $this->assertFalse($guard->allowRecoveryEmailTo(' victim@example.com'));
        $this->assertTrue($guard->allowRecoveryEmailTo('other@example.com'));
    }

    public function testPasswordIsCheckedOnlyForARealManager(): void
    {
        $hash = (new PasswordHasher())->hash('right');
        $guard = $this->guard();

        $this->assertTrue($guard->verifyPassword((object)['password' => $hash], 'right'));
        $this->assertFalse($guard->verifyPassword((object)['password' => $hash], 'wrong'));
        $this->assertFalse($guard->verifyPassword((object)['password' => $hash], ''));
        $this->assertFalse($guard->verifyPassword(null, 'right'));
        $this->assertFalse($guard->verifyPassword((object)['password' => ''], ''));
    }

    /** Старий хеш (APR1) і далі пускає: вирівнювання часу не ламає перевірку. */
    public function testLegacyHashStillVerifies(): void
    {
        $guard = $this->guard();
        $legacy = (object)['password' => self::APR1_LEGACY_PASS];

        $this->assertTrue($guard->verifyPassword($legacy, 'legacy-pass'));
        $this->assertFalse($guard->verifyPassword($legacy, 'not-it'));
    }

    /**
     * Час відповіді не видає, чи існує логін: вигаданий логін, порожній пароль і
     * старий швидкий хеш тривають стільки ж, скільки хибний пароль до сучасного
     * хеша. В обидва боки, з грубою межею.
     *
     * Під навантаженням той самий виклик сповільнюється вчетверо (сусідній потік
     * ядра, частота), тож еталон і випадки міряються впереміш, у кожному раунді в
     * новому порядку, і порівнюється медіана відношень у раунді. Міряється
     * процесорний час: настінний додає секунди витіснення, яких код не робив.
     */
    public function testTimingDoesNotRevealTheAccount(): void
    {
        $guard = $this->guard();
        $modern = (object)['password' => (new PasswordHasher())->hash('right')];
        $legacy = (object)['password' => self::APR1_LEGACY_PASS];

        $reference = 'еталон';
        $calls = [
            $reference => fn() => $guard->verifyPassword($modern, 'wrong'),
            'вигаданий логін' => fn() => $guard->verifyPassword(null, 'wrong'),
            'вигаданий логін, порожній пароль' => fn() => $guard->verifyPassword(null, ''),
            'існуючий логін, порожній пароль' => fn() => $guard->verifyPassword($modern, ''),
            'старий хеш APR1' => fn() => $guard->verifyPassword($legacy, 'wrong'),
        ];

        $ratios = [];
        for ($round = 0; $round < 5; $round++) {
            $times = [];
            $names = array_keys($calls);
            shuffle($names);
            foreach ($names as $name) {
                $start = $this->cpuMicroseconds();
                $calls[$name]();
                $times[$name] = $this->cpuMicroseconds() - $start;
            }
            foreach ($times as $name => $time) {
                if ($name !== $reference) {
                    $ratios[$name][] = $time / $times[$reference];
                }
            }
        }

        foreach ($ratios as $name => $perRound) {
            $ratio = $this->median($perRound);
            $this->assertGreaterThan(0.5, $ratio, $name . ': помітно швидше');
            $this->assertLessThan(2.5, $ratio, $name . ': помітно довше');
        }
    }

    private function cpuMicroseconds(): int
    {
        $usage = getrusage();

        return ($usage['ru_utime.tv_sec'] + $usage['ru_stime.tv_sec']) * 1_000_000
            + $usage['ru_utime.tv_usec'] + $usage['ru_stime.tv_usec'];
    }

    /** @param list<float> $values */
    private function median(array $values): float
    {
        sort($values);
        $middle = intdiv(count($values), 2);

        return count($values) % 2 ? $values[$middle] : ($values[$middle - 1] + $values[$middle]) / 2;
    }

    private function guard(): AdminLoginGuard
    {
        // Наближення до utf8mb4_unicode_ci для тестів: без регістру, діакритики
        // й пробілів у кінці. Справжній ключ рахує база.
        $key = new class extends ManagerLoginKey {
            public function __construct()
            {
            }

            public function of(string $login): string
            {
                return 'w:' . strtolower(rtrim(strtr($login, ['é' => 'e', 'É' => 'E', 'í' => 'i', 'ó' => 'o', 'Ó' => 'O']), ' '));
            }
        };

        return new AdminLoginGuard(new AttemptLimiter($this->dir, 10, 300), new Managers(), $key);
    }
}
