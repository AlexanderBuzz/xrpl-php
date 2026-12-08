<?php declare(strict_types=1);

namespace Hardcastle\XRPL_PHP\Test\Models\Account;

use donatj\MockWebServer\MockWebServer;
use Hardcastle\XRPL_PHP\Client\JsonRpcClient;
use Hardcastle\XRPL_PHP\Models\Account\AccountCurrenciesRequest;
use Hardcastle\XRPL_PHP\Models\Account\AccountCurrenciesResponse;
use Hardcastle\XRPL_PHP\Models\Account\NorippleCheckRequest;
use Hardcastle\XRPL_PHP\Models\Account\NorippleCheckResponse;
use Hardcastle\XRPL_PHP\Test\MockRippled\RpcMethodResponse;
use PHPUnit\Framework\TestCase;

/**
 * account_currencies and noripple_check answer in pages since rippled 3.5.0:
 * a result with a `marker` continues when the next request passes it back.
 */
final class PagedAccountRequestsTest extends TestCase
{
    private const ACCOUNT = 'rf1BiGeXwwQoi8Z2ueFYTEXSwuJYfV2Jpn';

    /** A marker as rippled 3.5.0 formats it: entry key, then owner directory page. */
    private const MARKER = 'E0311EB450B6177F969B94DBDDA83E99B7A0576ACD9079573876F16C0C004F06,0';

    private static MockWebServer $server;

    public static function setUpBeforeClass(): void
    {
        self::$server = new MockWebServer();
        self::$server->start();
    }

    public static function tearDownAfterClass(): void
    {
        self::$server->stop();
    }

    public function testAccountCurrenciesTakesLimitAndMarker(): void
    {
        $request = new AccountCurrenciesRequest(account: self::ACCOUNT, limit: 10, marker: self::MARKER);

        $this->assertSame(
            ['account' => self::ACCOUNT, 'limit' => 10, 'marker' => self::MARKER],
            $request->getBody()['params'][0]
        );
    }

    public function testNorippleCheckTakesAMarker(): void
    {
        $request = new NorippleCheckRequest(account: self::ACCOUNT, role: 'gateway', limit: 10, marker: self::MARKER);

        $this->assertSame(
            ['account' => self::ACCOUNT, 'role' => 'gateway', 'limit' => 10, 'marker' => self::MARKER],
            $request->getBody()['params'][0]
        );
    }

    public function testWithoutPagingNothingChanges(): void
    {
        $this->assertSame(
            ['account' => self::ACCOUNT],
            (new AccountCurrenciesRequest(self::ACCOUNT))->getBody()['params'][0]
        );
    }

    /**
     * NorippleCheckResponse had the request's constructor until 4.1.0, so the
     * client's `new NorippleCheckResponse($payload)` threw a TypeError for
     * every answer.
     */
    public function testTheClientReturnsANorippleCheckResponse(): void
    {
        self::$server->setDefaultResponse(new RpcMethodResponse([
            'noripple_check' => [
                'ledger_current_index' => 5,
                'problems' => ['You should immediately set your default ripple flag'],
                'limit' => 1,
                'marker' => self::MARKER,
            ],
        ]));
        $client = new JsonRpcClient(self::$server->getServerRoot());

        $response = $client->syncRequest(new NorippleCheckRequest(account: self::ACCOUNT, role: 'gateway', limit: 1));

        $this->assertInstanceOf(NorippleCheckResponse::class, $response);
        $this->assertSame(self::MARKER, $response->getResult()['marker']);
    }

    public function testTheClientReturnsAnAccountCurrenciesPage(): void
    {
        self::$server->setDefaultResponse(new RpcMethodResponse([
            'account_currencies' => [
                'ledger_current_index' => 5,
                'receive_currencies' => ['USD'],
                'send_currencies' => [],
                'validated' => false,
                'limit' => 1,
                'marker' => self::MARKER,
            ],
        ]));
        $client = new JsonRpcClient(self::$server->getServerRoot());

        $response = $client->syncRequest(new AccountCurrenciesRequest(account: self::ACCOUNT, limit: 1));

        $this->assertInstanceOf(AccountCurrenciesResponse::class, $response);
        $this->assertSame(self::MARKER, $response->getResult()['marker']);
    }
}
