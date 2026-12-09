<?php declare(strict_types=1);

namespace Hardcastle\XRPL_PHP\Test\Core\RippleBinaryCodec\Definitions;

use Exception;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Hardcastle\XRPL_PHP\Core\RippleBinaryCodec\BinaryCodec;
use Hardcastle\XRPL_PHP\Core\RippleBinaryCodec\Definitions\Definitions;
use Hardcastle\XRPL_PHP\Core\RippleBinaryCodec\Definitions\FieldHeader;

/**
 * The bundled definitions.json has to be rippled 3.5.0.
 *
 * The file is what a node reports through server_definitions, taken
 * verbatim, with the node's digest in "hash". It came from a Testnet node
 * running 3.5.0-rc6; every field (type and nth), transaction type, ledger
 * entry type and result code, and the new flag tables, match the protocol
 * macros of the 3.5.0 tag. The counts and the digest pin the whole
 * inventory; the named entries are the ones recent releases added, renamed
 * or dropped, so a regression names the culprit. The default instance is the
 * bundled file and nothing else; one check reads the file directly to say so.
 */
final class Rippled350ParityTest extends TestCase
{
    private const ACCOUNT = 'rPT1Sjq2YGrBMTttX4GZHjKu9dyfzbpAYe';

    private const OTHER_ACCOUNT = 'rHb9CJAWyB4rj91VRWn96DkukG4bwdtyTh';

    private const HASH = 'ABABABABABABABABABABABABABABABABABABABABABABABABABABABABABABABAB';

    private const DEFINITIONS_PATH = __DIR__
        . '/../../../../src/Core/RippleBinaryCodec/Definitions/definitions.json';

    /**
     * The digest s.altnet.rippletest.net reported for its definitions on
     * 2026-12-09, running rippled 3.5.0-rc6.
     */
    private const RIPPLED_3_5_0_HASH = 'E4538EC5BCAC8A5811C7DB7311A426E108C6545E7481652DE8F2A8FDC7425191';

    private static function bundled(): array
    {
        return json_decode((string) file_get_contents(self::DEFINITIONS_PATH), true, 512, JSON_THROW_ON_ERROR);
    }

    public function testInventoryMatchesRippled350(): void
    {
        $raw = self::bundled();

        $this->assertSame(self::RIPPLED_3_5_0_HASH, $raw['hash']);
        $this->assertCount(31, $raw['TYPES']);
        $this->assertCount(33, $raw['LEDGER_ENTRY_TYPES']);
        $this->assertCount(87, $raw['TRANSACTION_TYPES']);
        $this->assertCount(203, $raw['TRANSACTION_RESULTS']);
        $this->assertCount(376, $raw['FIELDS']);
        $this->assertCount(87, $raw['TRANSACTION_FORMATS'], 'the 86 real types plus "common"; Invalid has no format');
        $this->assertCount(33, $raw['LEDGER_ENTRY_FORMATS']);
    }

    /**
     * Ledger entries, transaction types and result codes added in 3.3.0 and
     * 3.5.0.
     */
    public static function newOrdinalProvider(): array
    {
        return [
            'Sponsorship ledger entry' => ['LedgerEntryType', 'Sponsorship', 144],
            'ConfidentialMPTConvert' => ['TransactionType', 'ConfidentialMPTConvert', 85],
            'ConfidentialMPTMergeInbox' => ['TransactionType', 'ConfidentialMPTMergeInbox', 86],
            'ConfidentialMPTConvertBack' => ['TransactionType', 'ConfidentialMPTConvertBack', 87],
            'ConfidentialMPTSend' => ['TransactionType', 'ConfidentialMPTSend', 88],
            'ConfidentialMPTClawback' => ['TransactionType', 'ConfidentialMPTClawback', 89],
            'SponsorshipTransfer' => ['TransactionType', 'SponsorshipTransfer', 90],
            'SponsorshipSet' => ['TransactionType', 'SponsorshipSet', 91],
            'temBAD_CIPHERTEXT' => ['TransactionResult', 'temBAD_CIPHERTEXT', -248],
            'tefNO_DST_PARTIAL' => ['TransactionResult', 'tefNO_DST_PARTIAL', -177],
            'tefBAD_PATH_COUNT' => ['TransactionResult', 'tefBAD_PATH_COUNT', -176],
            'terNO_PERMISSION' => ['TransactionResult', 'terNO_PERMISSION', -83],
            'tecBAD_PROOF' => ['TransactionResult', 'tecBAD_PROOF', 199],
            'tecNO_SPONSOR_PERMISSION' => ['TransactionResult', 'tecNO_SPONSOR_PERMISSION', 200],
            'TransactionProposal ledger entry (3.5.0)' => ['LedgerEntryType', 'TransactionProposal', 145],
            'ConfidentialMPTMirrorUpdate (3.5.0)' => ['TransactionType', 'ConfidentialMPTMirrorUpdate', 92],
            'ConfidentialMPTHolderKeyUpdate (3.5.0)' => ['TransactionType', 'ConfidentialMPTHolderKeyUpdate', 93],
            'TransactionProposalCancel (3.5.0)' => ['TransactionType', 'TransactionProposalCancel', 94],
            'TransactionProposalCreate (3.5.0)' => ['TransactionType', 'TransactionProposalCreate', 95],
            'temINVALID_BYTECODE (3.5.0)' => ['TransactionResult', 'temINVALID_BYTECODE', -247],
            'tefNO_BYTECODE (3.5.0)' => ['TransactionResult', 'tefNO_BYTECODE', -175],
            'tefBYTECODE_NOT_INCLUDED (3.5.0)' => ['TransactionResult', 'tefBYTECODE_NOT_INCLUDED', -174],
            'tefTEMP_DISABLED (3.5.0)' => ['TransactionResult', 'tefTEMP_DISABLED', -173],
            'tefEXCEEDS_LIMIT (3.5.0)' => ['TransactionResult', 'tefEXCEEDS_LIMIT', -172],
            'terTICKET_RESERVED (3.5.0)' => ['TransactionResult', 'terTICKET_RESERVED', -82],
            'tecOUT_OF_GAS (3.5.0)' => ['TransactionResult', 'tecOUT_OF_GAS', 201],
            'tecBYTECODE_REJECTED (3.5.0)' => ['TransactionResult', 'tecBYTECODE_REJECTED', 202],
        ];
    }

    #[DataProvider('newOrdinalProvider')]
    public function testNewOrdinalResolvesBothWays(string $field, string $name, int $ordinal): void
    {
        $definitions = Definitions::getInstance();

        $this->assertEquals($ordinal, $definitions->mapSpecificFieldFromValue($field, $name));
        $this->assertEquals($name, $definitions->mapValueToSpecificField($field, $ordinal));
    }

    /**
     * Fields added in 3.3.0, 3.4.0 and 3.5.0, one per type they introduce
     * to, plus the rename and the four key epochs, which ripple-binary-codec
     * carried before any release had them.
     */
    public static function newFieldProvider(): array
    {
        return [
            'ImmutableFlags (was MutableFlags)' => ['ImmutableFlags', 'UInt32', 53],
            'SponsorFlags' => ['SponsorFlags', 'UInt32', 74],
            'SubscriptionDate (3.4.0)' => ['SubscriptionDate', 'UInt32', 75],
            'RedemptionDate (3.4.0)' => ['RedemptionDate', 'UInt32', 76],
            'SponseeNode' => ['SponseeNode', 'UInt64', 33],
            'ObjectID' => ['ObjectID', 'Hash256', 41],
            'FeeAmount' => ['FeeAmount', 'Amount', 32],
            'ZKProof' => ['ZKProof', 'Blob', 37],
            'Sponsor' => ['Sponsor', 'AccountID', 27],
            'RemainingOwnerCountDelta' => ['RemainingOwnerCountDelta', 'Int32', 2],
            'SponsorSignature' => ['SponsorSignature', 'STObject', 38],
            'LEVersion (3.4.0)' => ['LEVersion', 'UInt8', 6],
            'ContractResult (3.4.0)' => ['ContractResult', 'UInt8', 21],
            'VaultKind (3.4.0)' => ['VaultKind', 'UInt8', 22],
            'IssuerKeyEpoch (3.5.0)' => ['IssuerKeyEpoch', 'UInt32', 77],
            'AuditorKeyEpoch (3.5.0)' => ['AuditorKeyEpoch', 'UInt32', 78],
            'IssuerKeyMirrorEpoch (3.5.0)' => ['IssuerKeyMirrorEpoch', 'UInt32', 79],
            'AuditorKeyMirrorEpoch (3.5.0)' => ['AuditorKeyMirrorEpoch', 'UInt32', 80],
            'Gas (3.5.0)' => ['Gas', 'UInt32', 84],
            'ProposalID (3.5.0)' => ['ProposalID', 'Hash256', 42],
            'Bytecode (3.5.0)' => ['Bytecode', 'Blob', 47],
            'SigningFor (3.5.0)' => ['SigningFor', 'AccountID', 32],
            'YieldUnrealized (3.5.0)' => ['YieldUnrealized', 'Number', 18],
            'VMReturnCode (3.5.0)' => ['VMReturnCode', 'Int32', 3],
            'ProposedTransaction (3.5.0)' => ['ProposedTransaction', 'STObject', 39],
        ];
    }

    #[DataProvider('newFieldProvider')]
    public function testNewFieldHasItsHeader(string $name, string $type, int $nth): void
    {
        $definitions = Definitions::getInstance();
        $typeCode = self::bundled()['TYPES'][$type];

        $this->assertEquals(
            new FieldHeader($typeCode, $nth),
            $definitions->getFieldHeaderFromName($name)
        );
        $this->assertEquals($name, $definitions->getFieldNameFromHeader(new FieldHeader($typeCode, $nth)));
    }

    /**
     * rippled 3.3.0 renamed sfMutableFlags to sfImmutableFlags, keeping the
     * ordinal. The old name is gone, so a transaction built with it fails
     * loudly instead of encoding under a name no node accepts.
     */
    public function testMutableFlagsIsGone(): void
    {
        $this->expectException(Exception::class);
        $this->expectExceptionMessage('Field MutableFlags not found');

        Definitions::getInstance()->getFieldHeaderFromName('MutableFlags');
    }

    /**
     * Nothing of another network is in the bundled file or in the default
     * instance. Until 3.0.0 the Xahau definitions were merged in and the
     * Hook fields had once sat in the file itself; both are gone, Xahau is a
     * set a caller injects (hardcastle/xahau-php ships it), and the default
     * instance is the file and nothing else.
     */
    public function testTheDefaultInstanceIsTheBundledFileAlone(): void
    {
        $raw = self::bundled();
        $names = array_column($raw['FIELDS'], 0);

        foreach (['HookOn', 'Hooks', 'EmittedTxn', 'HookParameters'] as $hookField) {
            $this->assertNotContains($hookField, $names);
        }
        $this->assertArrayNotHasKey('tecHOOK_REJECTED', $raw['TRANSACTION_RESULTS']);
        $this->assertArrayNotHasKey('URITokenMint', $raw['TRANSACTION_TYPES']);

        $default = Definitions::getInstance();
        $this->expectException(Exception::class);
        $this->expectExceptionMessage('Field HookOn not found');
        $default->getFieldHeaderFromName('HookOn');
    }

    /**
     * rippled keeps the value 198 reserved in TER.h, but no node since 3.4.0
     * reports the code; it is gone from the XRP Ledger file.
     */
    public function testDeprecatedDelegateCodeIsGone(): void
    {
        $this->assertArrayNotHasKey('tecNO_DELEGATE_PERMISSION', self::bundled()['TRANSACTION_RESULTS']);
    }

    /**
     * The types without a fixture in ripple-binary-codec, built by hand from
     * transactions.macro and ledger_entries.macro, plus the 3.4.0 fields on
     * the vault and the 3.5.0 fields on the escrow.
     */
    public static function roundtripProvider(): array
    {
        $common = [
            'Account' => self::ACCOUNT,
            'Fee' => '12',
            'Sequence' => 1,
            'SigningPubKey' => '',
        ];
        $proposed = [
            'TransactionType' => 'Payment',
            'Account' => self::ACCOUNT,
            'Destination' => self::OTHER_ACCOUNT,
            'Amount' => '1000',
            'Fee' => '12',
            'Sequence' => 2,
            'SigningPubKey' => '',
        ];

        return [
            'SponsorshipSet' => [$common + [
                'TransactionType' => 'SponsorshipSet',
                'CounterpartySponsor' => self::OTHER_ACCOUNT,
                'Sponsee' => self::OTHER_ACCOUNT,
                'FeeAmountDelta' => '1000',
                'MaxFee' => '5000',
                'RemainingOwnerCountDelta' => -3,
            ]],
            'SponsorshipTransfer' => [$common + [
                'TransactionType' => 'SponsorshipTransfer',
                'ObjectID' => self::HASH,
                'Sponsee' => self::OTHER_ACCOUNT,
            ]],
            'VaultCreate with the 3.4.0 fields' => [$common + [
                'TransactionType' => 'VaultCreate',
                'Asset' => ['currency' => 'XRP'],
                'VaultKind' => 1,
                'SubscriptionDate' => 800000000,
                'RedemptionDate' => 800100000,
            ]],
            'Sponsorship ledger entry' => [[
                'LedgerEntryType' => 'Sponsorship',
                'Flags' => 0,
                'PreviousTxnID' => self::HASH,
                'PreviousTxnLgrSeq' => 100,
                'Owner' => self::ACCOUNT,
                'Sponsee' => self::OTHER_ACCOUNT,
                'FeeAmount' => '1000',
                'MaxFee' => '5000',
                'RemainingOwnerCount' => 7,
                'OwnerNode' => '0000000000000000',
                'SponseeNode' => '0000000000000001',
            ]],
            'MPTokenIssuanceSet with the Confidential MPT keys' => [$common + [
                'TransactionType' => 'MPTokenIssuanceSet',
                'MPTokenIssuanceID' => '000004C463C52827307480341125DA0577DEFC38405B0E3E',
                'IssuerEncryptionKey' => '02' . self::HASH,
                'AuditorEncryptionKey' => '03' . self::HASH,
            ]],
            'TransactionProposalCreate (3.5.0)' => [$common + [
                'TransactionType' => 'TransactionProposalCreate',
                'ProposedTransaction' => $proposed,
                'Expiration' => 800000000,
            ]],
            'TransactionProposalCancel (3.5.0)' => [$common + [
                'TransactionType' => 'TransactionProposalCancel',
                'ProposalID' => self::HASH,
            ]],
            'TransactionProposal ledger entry (3.5.0)' => [[
                'LedgerEntryType' => 'TransactionProposal',
                'Flags' => 0,
                'PreviousTxnID' => self::HASH,
                'PreviousTxnLgrSeq' => 100,
                'Owner' => self::ACCOUNT,
                'ProposedTransaction' => $proposed,
                'Expiration' => 800000000,
                'OwnerNode' => '0000000000000000',
            ]],
            'ConfidentialMPTHolderKeyUpdate (3.5.0)' => [$common + [
                'TransactionType' => 'ConfidentialMPTHolderKeyUpdate',
                'Flags' => 0x00010000,
                'MPTokenIssuanceID' => '000004C463C52827307480341125DA0577DEFC38405B0E3E',
                'HolderEncryptionKey' => '02' . self::HASH,
                'ZKProof' => 'ABCD',
            ]],
            'EscrowCreate with the 3.5.0 fields' => [$common + [
                'TransactionType' => 'EscrowCreate',
                'Destination' => self::OTHER_ACCOUNT,
                'Amount' => '1000',
                'FinishAfter' => 800000000,
                'Bytecode' => '0061736D01000000',
                'Data' => 'ABCD',
            ]],
            'EscrowFinish with the 3.5.0 field' => [$common + [
                'TransactionType' => 'EscrowFinish',
                'Owner' => self::OTHER_ACCOUNT,
                'OfferSequence' => 7,
                'Gas' => 100000,
            ]],
        ];
    }

    #[DataProvider('roundtripProvider')]
    public function testRoundtrip(array $object): void
    {
        $codec = new BinaryCodec();

        $decoded = $codec->decode($codec->encode(json_encode($object, JSON_THROW_ON_ERROR)));

        ksort($object);
        ksort($decoded);
        $this->assertEquals($object, $decoded);
    }
}
