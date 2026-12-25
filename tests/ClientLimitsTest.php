<?php

namespace MxApi\Tests;

use MxApi\Core\Auth\ClientRecord;
use MxApi\Core\Config;
use MxApi\Core\Endpoint\AbstractEndpoint;
use MxApi\Core\Endpoint\EndpointContext;
use MxApi\Core\Http\Request;
use MxApi\Core\Http\Response;
use MxApi\Core\Kernel;
use MxApi\Core\Platform\PlatformUser;
use MxApi\Core\Security\ClientAddress;
use MxApi\Core\Security\SecretMask;
use MxApi\Endpoint\Auth\RevokeEndpoint;
use MxApi\Endpoint\Auth\TokenEndpoint;
use MxApi\Endpoint\Meta\EndpointsEndpoint;
use MxApi\Tests\Fake\FakePlatform;
use PHPUnit\Framework\TestCase;

/**
 * Требования спеки openspec/specs/access: вход, лимиты, повтор запросов,
 * журнал и ограничения клиента.
 */
class ClientLimitsTest extends TestCase
{
    /** @var FakePlatform */
    private $platform;

    /** @var WriteProbeEndpoint */
    private $endpoint;

    /** @var array */
    private $client = [
        'id' => 5,
        'name' => 'bridge',
        'client_key' => 'bridge-key',
        'user_id' => 2,
        'scopes' => ['demo.write', 'meta.read'],
        'active' => 1,
    ];

    protected function setUp(): void
    {
        $this->platform = new FakePlatform();
        $this->platform->users = [
            new PlatformUser(2, 'manager', false, true, false),
            new PlatformUser(3, 'admin', true, true, false),
        ];
        $this->platform->passwords = ['manager' => 'secret', 'admin' => 'secret'];
        foreach ([2, 3] as $id) {
            foreach (['mxapi_auth_token', 'mxapi_auth_revoke', 'mxapi_meta_read'] as $permission) {
                $this->platform->permissions[$id . '|' . $permission] = true;
            }
        }
        $this->client['secret_hash'] = password_hash('bridge-secret', PASSWORD_DEFAULT);
        $this->setClient();
        $this->endpoint = new WriteProbeEndpoint();
    }

    public function testPasswordGrantIsOffByDefault()
    {
        $response = $this->login($this->kernel(), 'manager', 'secret');

        $this->assertError($response, 403, 'password_grant_disabled');
    }

    public function testSudoPasswordGrantNeedsItsOwnSetting()
    {
        $kernel = $this->kernel(['password_grant' => true]);

        $this->assertSame(200, $this->login($kernel, 'manager', 'secret')->getStatus());
        $this->assertSame(401, $this->login($kernel, 'admin', 'secret')->getStatus());

        $kernel = $this->kernel(['password_grant' => true, 'password_grant_sudo' => true]);
        $this->assertSame(200, $this->login($kernel, 'admin', 'secret')->getStatus());
    }

    public function testLoginAttemptsAreLimitedAndReportedToPlatform()
    {
        $kernel = $this->kernel(['password_grant' => true, 'failure_limit_per_minute' => 0]);
        for ($i = 0; $i < 10; $i++) {
            $this->assertSame(401, $this->login($kernel, 'manager', 'wrong')->getStatus());
        }

        $response = $this->login($kernel, 'manager', 'secret');
        $this->assertSame(429, $response->getStatus());
        $this->assertArrayHasKey('Retry-After', $response->getHeaders());
        $this->assertSame(10, $this->platform->loginFailures[2]);

        $this->platform->time += 901;
        $this->assertSame(200, $this->login($kernel, 'manager', 'secret')->getStatus());
        $this->assertSame(0, $this->platform->loginFailures[2]);
    }

    public function testPasswordChangeInvalidatesPasswordToken()
    {
        $kernel = $this->kernel(['password_grant' => true]);
        $token = $this->login($kernel, 'manager', 'secret', 'meta.read')->getPayload()['data']['access_token'];
        $this->assertSame(200, $this->catalog($kernel, $token)->getStatus());

        $this->platform->passwords['manager'] = 'changed';
        $this->assertSame(401, $this->catalog($kernel, $token)->getStatus());
    }

    public function testRejectedRequestsAreLimitedByAddress()
    {
        $kernel = $this->kernel(['failure_limit_per_minute' => 3]);
        for ($i = 0; $i < 3; $i++) {
            $this->assertSame(401, $this->catalog($kernel, 'unknown')->getStatus());
        }
        $written = count($this->platform->journal);

        $this->assertSame(429, $this->catalog($kernel, 'unknown')->getStatus());
        $this->assertSame(429, $this->catalog($kernel, 'unknown')->getStatus());
        $this->assertCount($written + 1, $this->platform->journal, 'Отказы сверх лимита не раздувают журнал.');
        $this->assertSame(200, $this->catalog($kernel, $this->clientToken($kernel))->getStatus());
    }

    public function testRepeatedKeyReturnsStoredResponse()
    {
        $kernel = $this->kernel();
        $token = $this->clientToken($kernel);

        $first = $this->write($kernel, $token, ['value' => 'a'], 'key-1');
        $second = $this->write($kernel, $token, ['value' => 'a'], 'key-1');

        $this->assertSame($first->getPayload()['data'], $second->getPayload()['data']);
        $this->assertSame('true', $second->getHeaders()['Idempotency-Replayed']);
        $this->assertSame(1, $this->endpoint->calls);
        $this->assertError($this->write($kernel, $token, ['value' => 'b'], 'key-1'), 422, 'idempotency_key_reused');
        $this->assertError($this->write($kernel, $token, [], str_repeat('k', 101)), 400, 'idempotency_key_invalid');
    }

    public function testSameKeyIsRejectedWhileFirstRequestIsRunning()
    {
        $kernel = $this->kernel();
        $token = $this->clientToken($kernel);
        $inner = null;
        $this->endpoint->during = function () use ($kernel, $token, &$inner) {
            $this->endpoint->during = null;
            $inner = $this->write($kernel, $token, ['value' => 'a'], 'key-1');
        };

        $this->assertSame(200, $this->write($kernel, $token, ['value' => 'a'], 'key-1')->getStatus());
        $this->assertError($inner, 409, 'idempotency_in_progress');
        $this->assertSame(1, $this->endpoint->calls);
    }

    public function testKeysOfDifferentClientsDoNotIntersect()
    {
        $kernel = $this->kernel();
        $this->write($kernel, $this->clientToken($kernel), ['value' => 'a'], 'key-1');

        $this->setClient(['id' => 6]);
        $this->assertSame(200, $this->write($kernel, $this->clientToken($kernel), ['value' => 'a'], 'key-1')->getStatus());
        $this->assertSame(2, $this->endpoint->calls);
    }

    public function testTokenResponseIsNeverStored()
    {
        $kernel = $this->kernel();
        $first = $this->clientToken($kernel, ['Idempotency-Key' => 'same']);
        $second = $this->clientToken($kernel, ['Idempotency-Key' => 'same']);

        $this->assertNotSame($first, $second);
        $journal = json_encode($this->platform->journal);
        foreach ([$first, $second, 'bridge-secret'] as $secret) {
            $this->assertStringNotContainsString($secret, $journal);
        }
    }

    public function testSecretsAreMaskedAtAnyDepth()
    {
        $masked = SecretMask::mask(['name' => 'x', 'api_key' => 'k', 'nested' => ['Password' => 'p', 'id' => 1]]);

        $this->assertSame('x', $masked['name']);
        $this->assertSame(1, $masked['nested']['id']);
        $this->assertSame(SecretMask::PLACEHOLDER, $masked['api_key']);
        $this->assertSame(SecretMask::PLACEHOLDER, $masked['nested']['Password']);
        $this->assertArrayHasKey('_truncated', SecretMask::limit(['text' => str_repeat('x', 1000000)]));
    }

    public function testClientRestrictionsApplyToIssuedTokens()
    {
        $kernel = $this->kernel();
        $token = $this->clientToken($kernel);

        $this->setClient(['scopes' => ['meta.read']]);
        $this->assertSame(403, $this->write($kernel, $token, ['value' => 'a'])->getStatus());

        $this->setClient(['contexts' => ['web']]);
        $this->assertSame(403, $this->write($kernel, $token, ['value' => 'a'])->getStatus());
        $this->assertSame(0, $this->endpoint->calls);

        $this->setClient(['contexts' => ['mgr']]);
        $this->assertSame(200, $this->write($kernel, $token, ['value' => 'a'])->getStatus());
    }

    public function testArrayIsNotAcceptedForScalarParameter()
    {
        $kernel = $this->kernel();

        $this->assertSame(400, $this->write($kernel, $this->clientToken($kernel), ['value' => ['a']])->getStatus());
        $this->assertSame(0, $this->endpoint->calls);
    }

    public function testCatalogShowsOnlyDocumentedFields()
    {
        $kernel = $this->kernel(['catalog_filter' => 'all']);
        $payload = json_encode($this->catalog($kernel, $this->clientToken($kernel))->getPayload());

        $this->assertStringContainsString('demo.write', $payload);
        $this->assertStringNotContainsString('internal-note', $payload);
    }

    /**
     * @dataProvider addresses
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('addresses')]
    public function testClientAddress($remote, $forwarded, array $proxies, $expected)
    {
        $this->assertSame($expected, ClientAddress::resolve($remote, $forwarded, $proxies));
    }

    public static function addresses()
    {
        return [
            'без доверенных прокси' => ['203.0.113.1', '198.51.100.7', [], '203.0.113.1'],
            'адрес не из списка прокси' => ['203.0.113.1', '198.51.100.7', ['10.0.0.0/8'], '203.0.113.1'],
            'один прокси' => ['10.0.0.1', '198.51.100.7', ['10.0.0.0/8'], '198.51.100.7'],
            'цепочка читается справа' => ['10.0.0.1', '192.0.2.9, 198.51.100.7, 10.0.0.2', ['10.0.0.0/8'], '198.51.100.7'],
            'не адрес' => ['10.0.0.1', 'unknown', ['10.0.0.0/8'], '10.0.0.1'],
        ];
    }

    public function testIpv6SubnetIsOneAddress()
    {
        $this->assertSame(ClientAddress::bucket('2001:db8::1'), ClientAddress::bucket('2001:db8::ffff:2'));
        $this->assertNotSame(ClientAddress::bucket('2001:db8::1'), ClientAddress::bucket('2001:db8:0:1::1'));
        $this->assertSame('203.0.113.1', ClientAddress::bucket('::ffff:203.0.113.1'));
    }

    private function kernel(array $config = [])
    {
        $kernel = new Kernel($this->platform, new Config($config));
        $kernel->boot([
            new TokenEndpoint($kernel->getTokenService()),
            new RevokeEndpoint($kernel->getTokenService()),
            new EndpointsEndpoint($kernel->getRegistry()),
            $this->endpoint,
        ]);

        return $kernel;
    }

    private function setClient(array $changes = [])
    {
        $this->platform->clients = [new ClientRecord(array_merge($this->client, $changes))];
    }

    private function login(Kernel $kernel, $username, $password, $scope = 'meta.read')
    {
        return $kernel->handle(new Request('POST', '/auth/token', [], compact('username', 'password', 'scope'), [], '203.0.113.5'));
    }

    private function clientToken(Kernel $kernel, array $headers = [], $scope = 'demo.write meta.read')
    {
        $response = $kernel->handle(new Request('POST', '/auth/token', [], [
            'grant_type' => 'client_credentials',
            'client_id' => 'bridge-key',
            'client_secret' => 'bridge-secret',
            'scope' => $scope,
        ], $headers, '203.0.113.5'));
        $this->assertSame(200, $response->getStatus(), json_encode($response->getPayload()));

        return $response->getPayload()['data']['access_token'];
    }

    private function catalog(Kernel $kernel, $token)
    {
        return $kernel->handle(new Request('GET', '/meta/endpoints', [], [], ['authorization' => 'Bearer ' . $token], '203.0.113.5'));
    }

    private function write(Kernel $kernel, $token, array $body, $key = '')
    {
        $headers = ['authorization' => 'Bearer ' . $token, 'idempotency-key' => $key];

        return $kernel->handle(new Request('POST', '/demo/write', [], $body, $headers, '203.0.113.5'));
    }

    private function assertError(Response $response, $status, $code)
    {
        $this->assertSame($status, $response->getStatus());
        $this->assertSame($code, $response->getPayload()['error']['code']);
    }
}

class WriteProbeEndpoint extends AbstractEndpoint
{
    public $calls = 0;

    /** @var callable|null */
    public $during;

    protected function describe()
    {
        return [
            'id' => 'demo.write',
            'title' => 'Счётчик вызовов',
            'path' => '/demo/write',
            'methods' => ['POST'],
            'scope' => 'demo.write',
            'write' => true,
            'note' => 'internal-note',
            'parameters' => [['name' => 'value', 'type' => 'string']],
        ];
    }

    public function handle(Request $request, EndpointContext $context)
    {
        $this->readParams($request);
        $this->calls++;
        if ($this->during) {
            call_user_func($this->during);
        }

        return Response::success(['calls' => $this->calls]);
    }
}
