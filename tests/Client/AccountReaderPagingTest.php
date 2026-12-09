<?php declare(strict_types=1);

namespace Hardcastle\XRPL_PHP\Test\Client;

use donatj\MockWebServer\MockWebServer;
use donatj\MockWebServer\Response;
use donatj\MockWebServer\ResponseStack;
use Hardcastle\XRPL_PHP\Client\JsonRpcClient;
use PHPUnit\Framework\TestCase;

/**
 * The readers that follow a marker over several requests.
 *
 * getBalances() reads one ledger's state, so every request after the first
 * reads the ledger the first one reports; repeating 'validated' could mix two
 * ledger versions. getTransactions() pages through a range and keeps every
 * page in order.
 */
final class AccountReaderPagingTest extends TestCase
{
    private const ACCOUNT = 'rf1BiGeXwwQoi8Z2ueFYTEXSwuJYfV2Jpn';
    private const ISSUER = 'rHb9CJAWyB4rj91VRWn96DkukG4bwdtyTh';
    private const LEDGER_HASH = '4BC50C9B0D8515D3EAAE1E74B29A95804346C491EE1A95BF25E4AAB854A6A652';

    /** @psalm-suppress PropertyNotSetInConstructor */
    private MockWebServer $server;

    /** @psalm-suppress PropertyNotSetInConstructor */
    private JsonRpcClient $client;

    protected function setUp(): void
    {
        $this->server = new MockWebServer();
        $this->server->start();
        $this->client = new JsonRpcClient($this->server->getServerRoot());
    }

    protected function tearDown(): void
    {
        $this->server->stop();
    }

    public function testEveryBalancePageReadsTheLedgerTheFirstRequestReports(): void
    {
        $this->serve(
            ['account_data' => ['Balance' => '25000000'], 'ledger_index' => 100, 'validated' => true],
            ['lines' => [$this->line('USD', '10')], 'marker' => 'M1', 'ledger_index' => 100, 'validated' => true],
            ['lines' => [$this->line('EUR', '20')], 'ledger_index' => 100, 'validated' => true],
        );

        $balances = $this->client->getBalances(self::ACCOUNT);

        $this->assertSame([
            ['currency' => 'XRP', 'value' => '25'],
            ['value' => '10', 'currency' => 'USD', 'issuer' => self::ISSUER],
            ['value' => '20', 'currency' => 'EUR', 'issuer' => self::ISSUER],
        ], $balances);
        $this->assertSame(['account_info', 'validated', null], $this->sent(0));
        $this->assertSame(['account_lines', '100', null], $this->sent(1));
        $this->assertSame(['account_lines', '100', 'M1'], $this->sent(2));
    }

    public function testWithAPeerTheFirstLinesPageSetsTheLedger(): void
    {
        $this->serve(
            ['lines' => [$this->line('USD', '10')], 'marker' => 'M1', 'ledger_index' => 101, 'validated' => true],
            ['lines' => [$this->line('EUR', '20')], 'ledger_index' => 101, 'validated' => true],
        );

        $this->assertCount(2, $this->client->getBalances(self::ACCOUNT, peer: self::ISSUER));
        $this->assertSame(['account_lines', 'validated', null], $this->sent(0));
        $this->assertSame(['account_lines', '101', 'M1'], $this->sent(1));
    }

    public function testALedgerHashIsKeptAsItIs(): void
    {
        $this->serve(
            ['account_data' => ['Balance' => '25000000'], 'ledger_index' => 100, 'validated' => true],
            ['lines' => [$this->line('USD', '10')], 'marker' => 'M1', 'ledger_index' => 100, 'validated' => true],
            ['lines' => [], 'ledger_index' => 100, 'validated' => true],
        );

        $this->client->getBalances(self::ACCOUNT, ledgerHash: self::LEDGER_HASH, ledgerIndex: null);

        foreach ([0, 1, 2] as $offset) {
            $params = $this->params($offset);
            $this->assertSame(self::LEDGER_HASH, $params['ledger_hash']);
            $this->assertArrayNotHasKey('ledger_index', $params);
        }
    }

    public function testTheOpenLedgerIsReadAsItIs(): void
    {
        $this->serve(
            ['account_data' => ['Balance' => '25000000'], 'ledger_current_index' => 105, 'validated' => false],
            ['lines' => [$this->line('USD', '10')], 'marker' => 'M1', 'ledger_current_index' => 105, 'validated' => false],
            ['lines' => [], 'ledger_current_index' => 106, 'validated' => false],
        );

        $this->client->getBalances(self::ACCOUNT, ledgerIndex: 'current');

        $this->assertSame(['account_lines', 'current', 'M1'], $this->sent(2));
    }

    public function testTransactionPagesStayInOrder(): void
    {
        $this->serve(
            ['transactions' => [['hash' => 'A'], ['hash' => 'B']], 'marker' => ['ledger' => 9, 'seq' => 1], 'ledger_index_min' => 1, 'ledger_index_max' => 9],
            ['transactions' => [['hash' => 'C'], ['hash' => 'D']], 'marker' => ['ledger' => 5, 'seq' => 0], 'ledger_index_min' => 1, 'ledger_index_max' => 9],
            ['transactions' => [['hash' => 'E']], 'ledger_index_min' => 1, 'ledger_index_max' => 9],
        );

        $transactions = $this->client->getTransactions(self::ACCOUNT);

        $this->assertSame(['A', 'B', 'C', 'D', 'E'], array_column($transactions, 'hash'));
        $this->assertSame(['ledger' => 5, 'seq' => 0], $this->params(2)['marker']);
    }

    public function testTransactionPagesStopAtTheLimit(): void
    {
        $this->serve(
            ['transactions' => [['hash' => 'A'], ['hash' => 'B']], 'marker' => 'M1', 'ledger_index_min' => 1, 'ledger_index_max' => 9],
            ['transactions' => [['hash' => 'C'], ['hash' => 'D']], 'marker' => 'M2', 'ledger_index_min' => 1, 'ledger_index_max' => 9],
        );

        $transactions = $this->client->getTransactions(self::ACCOUNT, limit: 3);

        $this->assertSame(['A', 'B', 'C'], array_column($transactions, 'hash'));
    }

    /**
     * One canned JSON-RPC result per request, in order.
     */
    private function serve(array ...$results): void
    {
        $this->server->setResponseOfPath('/', new ResponseStack(...array_map(
            fn (array $result): Response => new Response(
                (string) json_encode(['result' => $result + ['status' => 'success']]),
                ['Content-Type' => 'application/json']
            ),
            $results
        )));
    }

    /**
     * @return array{string, mixed, mixed} method, ledger_index and marker of a request
     */
    private function sent(int $offset): array
    {
        $request = $this->server->getRequestByOffset($offset);
        $this->assertNotNull($request);
        $body = json_decode($request->getInput(), true);
        $params = $body['params'][0];

        return [$body['method'], $params['ledger_index'] ?? null, $params['marker'] ?? null];
    }

    /**
     * @return array<string, mixed> the params of a request
     */
    private function params(int $offset): array
    {
        $request = $this->server->getRequestByOffset($offset);
        $this->assertNotNull($request);

        return json_decode($request->getInput(), true)['params'][0];
    }

    /**
     * @return array<string, string> a trust line as account_lines reports it
     */
    private function line(string $currency, string $balance): array
    {
        return [
            'account' => self::ISSUER,
            'balance' => $balance,
            'currency' => $currency,
            'limit' => '1000',
            'limit_peer' => '0',
            'quality_in' => '0',
            'quality_out' => '0',
        ];
    }
}
