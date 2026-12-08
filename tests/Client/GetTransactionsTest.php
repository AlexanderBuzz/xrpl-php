<?php declare(strict_types=1);

namespace Hardcastle\XRPL_PHP\Test\Client;

use donatj\MockWebServer\MockWebServer;
use Hardcastle\XRPL_PHP\Client\JsonRpcClient;
use Hardcastle\XRPL_PHP\Test\MockRippled\RpcMethodResponse;
use PHPUnit\Framework\TestCase;

/**
 * account_tx searches a range of ledgers, and a ledger_index restricts that
 * range to one ledger (rippled AccountTx.cpp, parseLedgerArgs). Until 4.1.0
 * getTransactions() sent ledger_index 'validated' by default, so a call
 * without arguments returned the transactions of the last validated ledger
 * only - on the Testnet, none of an account's twelve.
 */
final class GetTransactionsTest extends TestCase
{
    private const ACCOUNT = 'rf1BiGeXwwQoi8Z2ueFYTEXSwuJYfV2Jpn';

    private static MockWebServer $server;

    /** @psalm-suppress PropertyNotSetInConstructor */
    private JsonRpcClient $client;

    public static function setUpBeforeClass(): void
    {
        self::$server = new MockWebServer();
        self::$server->start();
    }

    public static function tearDownAfterClass(): void
    {
        self::$server->stop();
    }

    protected function setUp(): void
    {
        self::$server->setDefaultResponse(new RpcMethodResponse([
            'account_tx' => [
                'account' => self::ACCOUNT,
                'ledger_index_min' => 1,
                'ledger_index_max' => 9,
                'transactions' => [['tx_json' => ['TransactionType' => 'Payment']]],
                'validated' => true,
            ],
        ]));
        $this->client = new JsonRpcClient(self::$server->getServerRoot());
    }

    public function testWithoutArgumentsTheWholeHistoryIsSearched(): void
    {
        $this->assertCount(1, $this->client->getTransactions(self::ACCOUNT));

        $this->assertSame(['account' => self::ACCOUNT], $this->sentParams());
    }

    public function testARangeIsSentWithoutALedger(): void
    {
        $this->client->getTransactions(self::ACCOUNT, ledgerIndexMin: 5, ledgerIndexMax: -1);

        $this->assertSame(
            ['account' => self::ACCOUNT, 'ledger_index_min' => 5, 'ledger_index_max' => -1],
            $this->sentParams()
        );
    }

    public function testOneLedgerIsStillAvailableOnRequest(): void
    {
        $this->client->getTransactions(self::ACCOUNT, ledgerIndex: 'validated');

        $this->assertSame(['account' => self::ACCOUNT, 'ledger_index' => 'validated'], $this->sentParams());
    }

    /**
     * @return array<string, mixed> the params of the last JSON-RPC call
     */
    private function sentParams(): array
    {
        $request = self::$server->getLastRequest();
        $this->assertNotNull($request);
        $body = json_decode($request->getInput(), true);

        return $body['params'][0];
    }
}
