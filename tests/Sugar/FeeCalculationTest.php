<?php declare(strict_types=1);

namespace Hardcastle\XRPL_PHP\Test\Sugar;

use donatj\MockWebServer\MockWebServer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Hardcastle\XRPL_PHP\Client\JsonRpcClient;
use Hardcastle\XRPL_PHP\Models\Transaction\Flags\BatchFlags;
use Hardcastle\XRPL_PHP\Test\MockRippled\RpcMethodResponse;

/**
 * The transaction cost that autofill() puts on a transaction.
 *
 * Most types pay the network fee, but AccountDelete, AMMCreate and
 * LedgerStateFix burn one owner reserve instead, EscrowFinish pays a surcharge
 * that scales with the size of its fulfillment, and the confidential MPT types
 * pay ten network fees. Both special cases were broken until 2.0.0 and had
 * no test, because the fee path needs four different rippled responses and the
 * mock server used to route by URL path rather than by JSON-RPC method.
 */
final class FeeCalculationTest extends TestCase
{
    private const ACCOUNT = 'rGWrZyQqhTp9Xu7G5Pkayo7bXjH4k4QYpf';

    private const DESTINATION = 'rpZc4mVfWUif9CRoHRKKcmhu1nx2xktxBo';

    /** The owner reserve rippled reports, in drops */
    private const RESERVE_INC = '2000000';

    // rippled sends this as a JSON number, not a string
    private const BASE_FEE_XRP = 0.00001;

    private const LEDGER_INDEX = 2908714;

    private const SEQUENCE = 1432;

    /** @psalm-suppress PropertyNotSetInConstructor */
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
        self::$server->setDefaultResponse(new RpcMethodResponse(self::results()));

        $this->client = new JsonRpcClient(self::$server->getServerRoot());
    }

    /**
     * What a synced node answers to each request of the autofill.
     *
     * @return array<string, array>
     */
    private static function results(): array
    {
        return [
            'server_info' => [
                'info' => [
                    'validated_ledger' => ['base_fee_xrp' => self::BASE_FEE_XRP],
                    'load_factor' => 1,
                ],
            ],
            'server_state' => [
                'state' => ['validated_ledger' => ['reserve_inc' => self::RESERVE_INC]],
            ],
            'account_info' => [
                'account_data' => ['Sequence' => self::SEQUENCE],
            ],
            'ledger' => ['ledger_index' => self::LEDGER_INDEX],
            'account_objects' => ['account_objects' => []],
        ];
    }

    /**
     * base_fee_xrp 0.00001 XRP = 10 drops, times the default cushion of 1.2,
     * rounded up.
     */
    public function testOrdinaryTransactionPaysTheNetworkFee(): void
    {
        $tx = $this->client->autofill([
            'TransactionType' => 'Payment',
            'Account' => self::ACCOUNT,
            'Destination' => self::DESTINATION,
            'Amount' => '1000',
        ]);

        $this->assertEquals('12', $tx['Fee']);
    }

    /**
     * AMMCreate burns one owner reserve. Before 2.0.0 it got the network fee
     * and every AMMCreate was rejected with telINSUF_FEE_P.
     */
    public function testAmmCreatePaysTheOwnerReserve(): void
    {
        $tx = $this->client->autofill([
            'TransactionType' => 'AMMCreate',
            'Account' => self::ACCOUNT,
            'Amount' => '1000',
            'Amount2' => ['currency' => 'USD', 'issuer' => self::DESTINATION, 'value' => '10'],
            'TradingFee' => 10,
        ]);

        $this->assertEquals(self::RESERVE_INC, $tx['Fee']);
    }

    public function testAccountDeletePaysTheOwnerReserve(): void
    {
        $tx = $this->client->autofill([
            'TransactionType' => 'AccountDelete',
            'Account' => self::ACCOUNT,
            'Destination' => self::DESTINATION,
        ]);

        $this->assertEquals(self::RESERVE_INC, $tx['Fee']);
    }

    /**
     * rippled charges LedgerStateFix one owner reserve, like AccountDelete.
     */
    public function testLedgerStateFixPaysTheOwnerReserve(): void
    {
        $tx = $this->client->autofill([
            'TransactionType' => 'LedgerStateFix',
            'Account' => self::ACCOUNT,
            'LedgerFixType' => 1,
            'Owner' => self::DESTINATION,
        ]);

        $this->assertEquals(self::RESERVE_INC, $tx['Fee']);
    }

    /**
     * rippled checks a reserve-priced fee against the reserve scaled for load
     * (Transactor::checkFee), as it does every other fee: 2 XRP x 2.5.
     */
    public function testOwnerReserveIsScaledForLoad(): void
    {
        self::$server->setDefaultResponse(new RpcMethodResponse([
            'server_info' => [
                'info' => [
                    'validated_ledger' => ['base_fee_xrp' => self::BASE_FEE_XRP],
                    'load_factor' => 2.5,
                ],
            ],
            'server_state' => [
                'state' => ['validated_ledger' => ['reserve_inc' => self::RESERVE_INC]],
            ],
            'account_info' => ['account_data' => ['Sequence' => self::SEQUENCE]],
            'ledger' => ['ledger_index' => self::LEDGER_INDEX],
            'account_objects' => ['account_objects' => []],
        ]));

        $tx = $this->client->autofill([
            'TransactionType' => 'AccountDelete',
            'Account' => self::ACCOUNT,
            'Destination' => self::DESTINATION,
        ]);

        $this->assertEquals('5000000', $tx['Fee']);
    }

    /**
     * An inner LedgerStateFix pays its reserve in full; maxFeeXrp caps only
     * the rest of the Batch fee: min(12 x 2 + 12, 100) + 2000000.
     */
    public function testInnerReserveIsNotCappedInABatch(): void
    {
        $client = new JsonRpcClient(self::$server->getServerRoot(), null, '0.0001');

        $tx = $client->autofill([
            'TransactionType' => 'Batch',
            'Account' => self::ACCOUNT,
            'Flags' => BatchFlags::tfAllOrNothing,
            'RawTransactions' => [
                ['RawTransaction' => [
                    'TransactionType' => 'LedgerStateFix',
                    'Account' => self::ACCOUNT,
                    'LedgerFixType' => 1,
                    'Owner' => self::DESTINATION,
                ]],
                ['RawTransaction' => [
                    'TransactionType' => 'Payment',
                    'Account' => self::ACCOUNT,
                    'Destination' => self::DESTINATION,
                    'Amount' => '1000',
                ]],
            ],
        ]);

        $this->assertEquals('2000036', $tx['Fee']);
    }

    /**
     * VaultCreate has no fee rule of its own in rippled and pays the network
     * fee.
     */
    public function testVaultCreatePaysTheNetworkFee(): void
    {
        $tx = $this->client->autofill([
            'TransactionType' => 'VaultCreate',
            'Account' => self::ACCOUNT,
            'Asset' => ['currency' => 'XRP'],
        ]);

        $this->assertEquals('12', $tx['Fee']);
    }

    /**
     * Every confidential MPT transactor adds nine network fees to the
     * ordinary one: 12 drops x 10.
     */
    #[DataProvider('confidentialMptTypes')]
    public function testConfidentialMptTransactionsPayTenNetworkFees(string $type): void
    {
        $tx = $this->client->autofill([
            'TransactionType' => $type,
            'Account' => self::ACCOUNT,
            'MPTokenIssuanceID' => '00000004A407AF5856CCF3C42619DAA925813FC955C72983',
        ]);

        $this->assertEquals('120', $tx['Fee']);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function confidentialMptTypes(): array
    {
        return [
            'ConfidentialMPTConvert' => ['ConfidentialMPTConvert'],
            'ConfidentialMPTConvertBack' => ['ConfidentialMPTConvertBack'],
            'ConfidentialMPTSend' => ['ConfidentialMPTSend'],
            'ConfidentialMPTClawback' => ['ConfidentialMPTClawback'],
            'ConfidentialMPTMergeInbox' => ['ConfidentialMPTMergeInbox'],
            'ConfidentialMPTHolderKeyUpdate' => ['ConfidentialMPTHolderKeyUpdate'],
            'ConfidentialMPTMirrorUpdate' => ['ConfidentialMPTMirrorUpdate'],
        ];
    }

    /**
     * The owner reserve is a protocol requirement, so maxFeeXrp must not cap
     * it - the default cap of 2 XRP is lower than many networks' reserve.
     */
    public function testOwnerReserveIsNotCappedByMaxFeeXrp(): void
    {
        $client = new JsonRpcClient(self::$server->getServerRoot(), null, '0.1');

        $tx = $client->autofill([
            'TransactionType' => 'AMMCreate',
            'Account' => self::ACCOUNT,
            'Amount' => '1000',
            'Amount2' => ['currency' => 'USD', 'issuer' => self::DESTINATION, 'value' => '10'],
            'TradingFee' => 10,
        ]);

        $this->assertEquals(self::RESERVE_INC, $tx['Fee']);
    }

    /**
     * The ordinary fee, in contrast, is capped.
     */
    public function testNetworkFeeIsCappedByMaxFeeXrp(): void
    {
        $client = new JsonRpcClient(self::$server->getServerRoot(), null, '0.000005');

        $tx = $client->autofill([
            'TransactionType' => 'Payment',
            'Account' => self::ACCOUNT,
            'Destination' => self::DESTINATION,
            'Amount' => '1000',
        ]);

        $this->assertEquals('5', $tx['Fee']);
    }

    /**
     * net fee x (33 + fulfillment bytes / 16), where the net fee is the
     * cushioned one, as in xrpl.js. The size used to be computed as
     * strlen($fulfillment / 2) instead of strlen($fulfillment) / 2, so the hex
     * string was cast to a number and the size was always 1 byte.
     */
    public function testEscrowFinishFeeScalesWithFulfillmentSize(): void
    {
        // 32 hex characters = 16 bytes, net fee 10 x 1.2 = 12 drops
        // -> 12 x (33 + 16/16) = 408
        $fulfillment = str_repeat('A0', 16);

        $tx = $this->client->autofill([
            'TransactionType' => 'EscrowFinish',
            'Account' => self::ACCOUNT,
            'Owner' => self::DESTINATION,
            'OfferSequence' => 7,
            'Fulfillment' => $fulfillment,
        ]);

        $this->assertEquals('408', $tx['Fee']);
    }

    /**
     * rippled divides the fulfillment size by 16 in whole blocks
     * (EscrowFinish::calculateBaseFee): 39 bytes cost 12 x (33 + 2).
     */
    public function testEscrowFinishCountsWholeFulfillmentBlocks(): void
    {
        $tx = $this->client->autofill([
            'TransactionType' => 'EscrowFinish',
            'Account' => self::ACCOUNT,
            'Owner' => self::DESTINATION,
            'OfferSequence' => 7,
            'Fulfillment' => str_repeat('A0', 39),
        ]);

        $this->assertEquals('420', $tx['Fee']);
    }

    /**
     * rippled adds one network fee per signature (Transactor::calculateBaseFee):
     * 12 x (1 + 2).
     */
    public function testMultisignedTransactionPaysOneNetworkFeePerSignature(): void
    {
        $tx = $this->client->autofill([
            'TransactionType' => 'Payment',
            'Account' => self::ACCOUNT,
            'Destination' => self::DESTINATION,
            'Amount' => '1000',
        ], 2);

        $this->assertEquals('36', $tx['Fee']);
    }

    /**
     * An owner reserve takes no signatures (Transactor::calculateOwnerReserveFee).
     */
    public function testMultisignedReservePaysTheReserveAlone(): void
    {
        $tx = $this->client->autofill([
            'TransactionType' => 'AccountDelete',
            'Account' => self::ACCOUNT,
            'Destination' => self::DESTINATION,
        ], 2);

        $this->assertEquals(self::RESERVE_INC, $tx['Fee']);
    }

    /**
     * A node error on any request of the autofill is an Exception with the
     * error, not a PHP Error from reading a result that is not there.
     *
     * @return array<string, array{string, array}>
     */
    public static function failingRequests(): array
    {
        $accountDelete = ['TransactionType' => 'AccountDelete', 'Destination' => self::DESTINATION];
        $payment = ['TransactionType' => 'Payment', 'Destination' => self::DESTINATION, 'Amount' => '1000'];

        return [
            'server_info' => ['server_info', $payment],
            'server_state' => ['server_state', $accountDelete],
            'account_objects' => ['account_objects', $accountDelete],
            'ledger' => ['ledger', $payment],
        ];
    }

    #[DataProvider('failingRequests')]
    public function testANodeErrorIsAnException(string $method, array $tx): void
    {
        $results = self::results();
        $results[$method] = ['error' => 'noNetwork', 'error_code' => 17, 'error_message' => 'Not synced to the network.'];
        self::$server->setDefaultResponse(new RpcMethodResponse($results));

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage($method . ': noNetwork');

        $this->client->autofill($tx + ['Account' => self::ACCOUNT]);
    }

    /**
     * A node that reports success but leaves out a field the autofill reads
     * gets an Exception naming the field. Before, info and ledger_index raised
     * a TypeError, a missing Sequence was set as null, and a missing
     * account_objects list let an AccountDelete through that the ledger would
     * reject while still burning its fee.
     *
     * @return array<string, array{string, array, array, string}>
     */
    public static function missingFields(): array
    {
        $accountDelete = ['TransactionType' => 'AccountDelete', 'Destination' => self::DESTINATION];
        $payment = ['TransactionType' => 'Payment', 'Destination' => self::DESTINATION, 'Amount' => '1000'];

        return [
            'info' => ['server_info', [], $payment, 'Could not read info from server_info'],
            'ledger_index' => ['ledger', [], $payment, 'Could not read ledger_index from ledger'],
            'Sequence' => ['account_info', ['account_data' => []], $payment, 'Could not read account_data.Sequence from account_info'],
            'account_objects' => ['account_objects', [], $accountDelete, 'Could not read account_objects from account_objects'],
        ];
    }

    #[DataProvider('missingFields')]
    public function testAMissingFieldIsAnException(string $method, array $result, array $tx, string $message): void
    {
        $results = self::results();
        $results[$method] = $result;
        self::$server->setDefaultResponse(new RpcMethodResponse($results));

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage($message);

        $this->client->autofill($tx + ['Account' => self::ACCOUNT]);
    }

    public function testGetLoadFactorThrowsOnANodeError(): void
    {
        self::$server->setDefaultResponse(new RpcMethodResponse([
            'server_info' => ['error' => 'noNetwork', 'error_code' => 17, 'error_message' => 'Not synced to the network.'],
        ]));

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('server_info: noNetwork');

        $this->client->getFeeCalculator()->getLoadFactor();
    }

    /**
     * A larger fulfillment has to cost more - with the old bug every size gave
     * the same fee.
     */
    public function testLargerFulfillmentCostsMore(): void
    {
        $small = $this->client->autofill([
            'TransactionType' => 'EscrowFinish',
            'Account' => self::ACCOUNT,
            'Owner' => self::DESTINATION,
            'OfferSequence' => 7,
            'Fulfillment' => str_repeat('A0', 16),
        ]);

        $large = $this->client->autofill([
            'TransactionType' => 'EscrowFinish',
            'Account' => self::ACCOUNT,
            'Owner' => self::DESTINATION,
            'OfferSequence' => 7,
            'Fulfillment' => str_repeat('A0', 256),
        ]);

        $this->assertGreaterThan((int)$small['Fee'], (int)$large['Fee']);
    }

    /**
     * autofill() fills in what the transaction does not carry already.
     */
    public function testAutofillSetsSequenceAndLastLedgerSequence(): void
    {
        $tx = $this->client->autofill([
            'TransactionType' => 'Payment',
            'Account' => self::ACCOUNT,
            'Destination' => self::DESTINATION,
            'Amount' => '1000',
        ]);

        $this->assertEquals(self::SEQUENCE, $tx['Sequence']);
        $this->assertEquals(self::LEDGER_INDEX + 20, $tx['LastLedgerSequence']);
    }

    /**
     * An account holding Escrows, PayChannels, RippleStates or Checks cannot be
     * deleted. The check was unreachable: it was guarded by
     * `!isset($tx['TransactionType'])` instead of a comparison against
     * AccountDelete, and it counted blockers with the JavaScript idiom
     * `$objects['length']`, which is an undefined key in PHP.
     */
    public function testAccountDeleteIsRejectedWhenBlockersExist(): void
    {
        self::$server->setDefaultResponse(new RpcMethodResponse([
            'server_info' => [
                'info' => [
                    'validated_ledger' => ['base_fee_xrp' => self::BASE_FEE_XRP],
                    'load_factor' => 1,
                ],
            ],
            'server_state' => [
                'state' => ['validated_ledger' => ['reserve_inc' => self::RESERVE_INC]],
            ],
            'account_info' => ['account_data' => ['Sequence' => self::SEQUENCE]],
            'ledger' => ['ledger_index' => self::LEDGER_INDEX],
            'account_objects' => [
                'account_objects' => [
                    ['LedgerEntryType' => 'Escrow'],
                ],
            ],
        ]));

        $this->expectExceptionMessage('cannot be deleted');

        $this->client->autofill([
            'TransactionType' => 'AccountDelete',
            'Account' => self::ACCOUNT,
            'Destination' => self::DESTINATION,
        ]);
    }

    /**
     * The blocker lookup must not run for other transaction types.
     */
    public function testOtherTypesAreNotCheckedForBlockers(): void
    {
        self::$server->setDefaultResponse(new RpcMethodResponse([
            'server_info' => [
                'info' => [
                    'validated_ledger' => ['base_fee_xrp' => self::BASE_FEE_XRP],
                    'load_factor' => 1,
                ],
            ],
            'account_info' => ['account_data' => ['Sequence' => self::SEQUENCE]],
            'ledger' => ['ledger_index' => self::LEDGER_INDEX],
            'account_objects' => [
                'account_objects' => [['LedgerEntryType' => 'Escrow']],
            ],
        ]));

        $tx = $this->client->autofill([
            'TransactionType' => 'Payment',
            'Account' => self::ACCOUNT,
            'Destination' => self::DESTINATION,
            'Amount' => '1000',
        ]);

        $this->assertEquals('12', $tx['Fee']);
    }
}
