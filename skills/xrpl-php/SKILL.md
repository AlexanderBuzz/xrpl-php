---
name: xrpl-php
description: Guides XRP Ledger development in PHP with the hardcastle/xrpl_php package. Use when generating or reviewing PHP code that talks to the XRP Ledger - wallets and keys, funding on the Testnet, building, autofilling, signing and submitting transactions, checking results, reading balances and ledger objects through the JSON-RPC API methods, transaction flags, tokens (IOU, MPT, RLUSD), NFTs, credentials and permissioned domains, AMM, payment channel claims, the binary codec and custom definitions for other networks. HTTP calls are synchronous by default and built on Guzzle.
license: MIT
compatibility: Requires PHP 8.2+, ext-bcmath, ext-gmp and Composer
metadata:
  version: "1.3.4"
  sdk_version: "4.3.0"
  last_updated: "2026-12-11"
---

# XRPL PHP SDK (`hardcastle/xrpl_php`)

## Overview

`hardcastle/xrpl_php` is a PHP 8.2+ library for the XRP Ledger, at parity with rippled 3.5.0. Root namespace `Hardcastle\XRPL_PHP`. It talks to a node over JSON-RPC (not WebSocket), signs locally with secp256k1 or Ed25519, and ships the binary codec, address codec, every transaction model, every flag as a named constant, and request classes for the public API methods. The reference files in `references/` are generated from the code and list every model field, flag and request parameter; grep them for exact names.

## Installation

```bash
composer require hardcastle/xrpl_php
```

> All examples assume `<?php declare(strict_types=1);`, `require 'vendor/autoload.php';` and the `use` imports shown. Transactions are plain PHP arrays with the ledger's own field names (`TransactionType`, `Account`, ...). Amounts of XRP are strings in drops (1 XRP = 1,000,000 drops), never floats.

## 1. Client and networks

```php
use Hardcastle\XRPL_PHP\Client\JsonRpcClient;

$client = new JsonRpcClient('testnet');            // alias: mainnet | testnet | devnet
$client = new JsonRpcClient('https://xrplcluster.com'); // or any JSON-RPC URL
```

The constructor also takes `?float $feeCushion` (default 1.2), `?string $maxFeeXrp` (default `'2'`), `float $timeout` (seconds, default 3.0) and `?Definitions $definitions` (see §9). Network URLs and IDs live in `Hardcastle\XRPL_PHP\Core\Networks::getNetwork('testnet')`.

## 2. Wallets and keys

```php
use Hardcastle\XRPL_PHP\Wallet\Wallet;
use Hardcastle\XRPL_PHP\Core\RippleKeyPairs\KeyPair;

$wallet = Wallet::generate();                 // Ed25519 by default
$wallet = Wallet::generate(KeyPair::EC);      // secp256k1
$wallet = Wallet::fromSeed(getenv('XRPL_SEED')); // algorithm follows from the seed

$wallet->getAddress();       // r... classic address (same as getClassicAddress())
$wallet->getPublicKey();     // hex, ED... for Ed25519, 02/03... for secp256k1
$wallet->getSeed();          // s... - never log it
$wallet->getXAddress(1337, isTestnet: true);
```

A generated wallet does not exist on the ledger until it holds the reserve (funded by a Payment). On the Testnet, the faucet does that:

```php
$wallet = $client->fundWallet();          // new, funded wallet
$wallet = $client->fundWallet($wallet);   // fund an existing one
```

## 3. Transactions: build, autofill, sign, submit, check

The lifecycle every ledger change goes through. `autofill()` fills `Sequence`, `Fee` (per transaction type, including the reserve for `AccountDelete`/`AMMCreate`/`LedgerStateFix`, ten network fees for the confidential MPT types and the fulfillment surcharge for `EscrowFinish`) and `LastLedgerSequence`. `sign()` returns `tx_blob` and `hash`. `submitAndWait()` submits and polls until the transaction is in a validated ledger or can never be.

```php
use Hardcastle\XRPL_PHP\Client\JsonRpcClient;
use Hardcastle\XRPL_PHP\Wallet\Wallet;
use function Hardcastle\XRPL_PHP\Sugar\xrpToDrops;

$client = new JsonRpcClient('testnet');
$wallet = Wallet::fromSeed(getenv('XRPL_SEED'));

$tx = [
    'TransactionType' => 'Payment',
    'Account' => $wallet->getAddress(),
    'Destination' => 'rPT1Sjq2YGrBMTttX4GZHjKu9dyfzbpAYe',
    'Amount' => xrpToDrops('10'),           // '10000000'
    'DestinationTag' => 12345,              // optional
];

$prepared = $client->autofill($tx);
$signed = $wallet->sign($prepared);         // ['tx_blob' => hex, 'hash' => hex]
$response = $client->submitAndWait($signed['tx_blob']);
$result = $response->getResult();

// A tec result is IN the ledger and cost the fee; only tesSUCCESS did what was asked.
if ($result['meta']['TransactionResult'] !== 'tesSUCCESS') {
    throw new RuntimeException("Payment failed: {$result['meta']['TransactionResult']} ({$result['hash']})");
}
echo $result['hash'];
```

The short form does autofill and signing for you:

```php
$response = $client->submitAndWait($tx, autofill: true, wallet: $wallet);
```

`submit()` has the same signature and returns at once with the preliminary `engine_result` (`getResult()['engine_result']`); it is the wrong call for anything that has to be sure. Neither method retries. `submitAndWait()` throws an `Exception` when the ledger passed `LastLedgerSequence` without including the transaction, with the preliminary result in the message.

Transaction models are optional and typed: `new Payment([...])` validates the type and gives `toArray()`; every field of every type is in `references/transactions.md`.

## 4. Amounts

```php
use function Hardcastle\XRPL_PHP\Sugar\xrpToDrops;
use function Hardcastle\XRPL_PHP\Sugar\dropsToXrp;

'Amount' => xrpToDrops('1.5');                                    // XRP: drops as a string
'Amount' => ['currency' => 'USD', 'issuer' => $issuer, 'value' => '25'];  // issued token (IOU)
'Amount' => ['mpt_issuance_id' => $issuanceId, 'value' => '1000'];       // Multi-Purpose Token
dropsToXrp('1500000');                                            // '1.5'
```

Rules the ledger enforces, which the SDK checks where it can: drops are integers up to 10^17; `xrpToDrops()` throws on more than six decimals rather than rounding; an issued value has at most 16 significant digits and an exponent between -96 and 80; `'XRP'` is never a `currency` in the array form. The codec canonicalizes issued values (`'123.4000'` becomes `'123.4'` in the signed blob), so compare amounts after a round trip through `BinaryCodec::decode()`, not against the input string.

Currency codes longer than three characters are 40 hex characters: `CoreUtilities::encodeCustomCurrency('MyToken')` and `decodeCustomCurrency()`. `Hardcastle\XRPL_PHP\Core\Stablecoin\RLUSD::getAmount('mainnet', '10')` and `USDC::getAmount(...)` build the IOU array for those stablecoins with the right issuer per network.

## 5. Flags

Never write flag numbers. Every `tf`, `asf` and `lsf` flag rippled defines is a constant under rippled's own name; `references/flags.md` lists them all.

```php
use Hardcastle\XRPL_PHP\Models\Transaction\Flags\PaymentFlags;
use Hardcastle\XRPL_PHP\Models\Transaction\Flags\AccountSetAsfFlags;
use Hardcastle\XRPL_PHP\Models\Ledger\Flags\AccountRootFlags;

'Flags' => PaymentFlags::tfPartialPayment,                 // bit flags: combine with |
'SetFlag' => AccountSetAsfFlags::asfRequireDest,           // AccountSet: one asf value per transaction
AccountRootFlags::parse($accountData['Flags']);            // ['lsfRequireDestTag', 'lsfDefaultRipple']
AccountRootFlags::has($accountData['Flags'], AccountRootFlags::lsfGlobalFreeze);
```

## 6. Reading the ledger

Convenience readers on the client:

```php
$client->getXrpBalance($address);        // '99.999988' (XRP, not drops)
$client->getBalances($address);          // [['currency' => 'XRP', 'value' => ...], ['currency' => 'USD', 'issuer' => ..., 'value' => ...]]
$client->getTransactions($address);      // account_tx, every validated ledger the server has
$client->getOrderbook($takerGets, $takerPays);
$client->getFeeXrp();                    // current fee in XRP, cushioned
$client->getLedgerIndex();
```

Anything else is a request class, one per API method (`references/methods.md`):

```php
use Hardcastle\XRPL_PHP\Models\Account\AccountInfoRequest;
use Hardcastle\XRPL_PHP\Models\Transaction\TxRequest;
use Hardcastle\XRPL_PHP\Models\ErrorResponse;

$response = $client->syncRequest(new AccountInfoRequest(account: $address, ledgerIndex: 'validated'));
if ($response instanceof ErrorResponse) {
    throw new RuntimeException($response->getError());   // e.g. actNotFound
}
$accountData = $response->getResult()['account_data'];

$tx = $client->syncRequest(new TxRequest($hash))->getResult();

// Asynchronous: request() returns a Guzzle promise resolving to the same response object
$response = $client->request(new AccountInfoRequest(account: $address))->wait();

// A method without a request class
$raw = $client->rawSyncRequest('POST', '', json_encode(['method' => 'server_definitions', 'params' => [[]]]));
$json = json_decode((string) $raw->getBody(), true);
```

Lists come in pages. A result with a `marker` is incomplete; pass the marker back with the same `limit` until none comes back. On a public server the `account_*` methods and `noripple_check` raise a `limit` below 10 to 10; `book_offers` takes 1 and up, `ledger_data` 1 up to its page size (with `limit: 0` it returns an empty page whose marker leads back to the same page, so a loop never ends).

- Methods that read one ledger's state - `account_lines`, `account_objects`, `account_offers`, `account_channels`, `ledger_data`, and since rippled 3.5.0 `account_currencies` and `noripple_check` - read every page from the same ledger: the first from `'validated'`, the rest from the `ledger_index` the first one reports. Repeating `'validated'` can mix two ledger versions. The loop below does that; `examples/paging.php` runs it for `account_currencies` and `noripple_check`, and `$client->getBalances()` reads its XRP balance and every page of trust lines that way.
- `account_tx` pages through a range of ledgers instead. Keep `ledgerIndexMin` and `ledgerIndexMax` (-1 for the whole range the server has) the same on every page and pass only the marker; do not set `ledgerIndex`, which narrows the history to one ledger. Its result reports `ledger_index_min` and `ledger_index_max`, not `ledger_index`. `$client->getTransactions()` pages this way and by default searches every validated ledger the server has; 4.1.0 and earlier defaulted to `ledgerIndex: 'validated'` and found only that one ledger's transactions, so pass `ledgerIndex: null` there.

```php
use Hardcastle\XRPL_PHP\Models\Account\AccountLinesRequest;
use Hardcastle\XRPL_PHP\Models\ErrorResponse;

$lines = [];
$marker = null;
$ledgerIndex = 'validated';
do {
    $response = $client->syncRequest(new AccountLinesRequest(
        account: $address, ledgerIndex: $ledgerIndex, limit: 200, marker: $marker
    ));
    if ($response instanceof ErrorResponse) {
        throw new RuntimeException($response->getError());
    }
    $result = $response->getResult();
    $ledgerIndex = (string) $result['ledger_index'];   // every further page from this ledger
    $lines = array_merge($lines, $result['lines']);
    $marker = $result['marker'] ?? null;
} while ($marker !== null);
```

## 7. Signing details

- `sign()` refuses a transaction that already carries `TxnSignature` or `Signers` (`ValidationException`).
- `Wallet::verifySignature($txBlob)` checks a blob somebody else signed, offline, against its `SigningPubKey` (or a key passed as second argument; Xahau and other networks pass their `Definitions` third). `$wallet->verifyTransaction($txBlob)` checks against the wallet's own key, so a foreign blob is `false` there. Both accept only canonical signatures, as rippled does: a high-S or padded-DER secp256k1 signature or an Ed25519 signature with S above the group order is `false`, though it is valid mathematics, because it is a second blob with a different hash for the same transaction. They prove who signed, not that the key may sign for `Account` or `Delegate` (master key, regular key and granted permissions are ledger state), and they throw `ValidationException` for a multi-signed blob, which has no `TxnSignature`.
- Multisign: `$signer->sign($tx, true)` signs as one of the account's signers and returns a blob whose transaction carries that signer's entry in `Signers` and an empty `SigningPubKey`; autofill with `signersCount` so the fee covers every signature. Collect the `Signers` entries of all signers into one transaction, **sorted by the numeric value of their `Account`** (rippled rejects other orders and the SDK does not sort them), and send it through `SubmitMultisignedRequest`.
- Never put a seed or private key into a log line, an exception message or a response; show the public key or address instead.
- Payment channel claims are signed and verified without a node: `$wallet->signPaymentChannelClaim($channelId, $amountDrops)` and `Wallet::verifyPaymentChannelClaim($channelId, $amountDrops, $signature, $publicKey)`. Amounts in drops. See `references/recipes.md`.
- `Hardcastle\XRPL_PHP\Utils\Hashes\HashLedger::hashSignedTx($txBlob)` gives the hash of a signed blob; `hashTx()` the ID of any transaction, which is what a Batch's inner transactions have.
- Delegated transactions (XLS-75): after the account grants permissions with `DelegateSet`, the delegate sends with `Account` = the delegating account and `Delegate` = its own address, and signs with its own wallet, `$delegate->sign($tx)`. `autofill()` takes the delegating account's `Sequence`; the fee comes from the delegate's balance. Permissions are transaction type names (`'Payment'`) or granular names (`Definitions::GRANULAR_PERMISSIONS`, e.g. `'AccountDomainSet'`). See `references/recipes.md`.
- Batch (XLS-56): a Batch of one account is signed with `sign()` like any transaction. With inner transactions of other accounts, each of those accounts signs the complete, autofilled Batch with `$wallet->signBatch($batch)`, returns it, and the outer account merges the copies with `Wallet::combineBatchSigners([$copy1, $copy2])`, sorted as the ledger requires, then calls `sign()` and submits. `BinaryCodec::encodeForSigningBatch()` is the payload. See `references/recipes.md`.
  - Fee: the autofill that runs before anyone signs sets `Fee`, and a later `autofill()` does not touch a set `Fee`. Pass the number of BatchSigners signatures to that first autofill as `'BatchSignatures' => n` (a hint the autofill removes), or unset `Fee` on the array `combineBatchSigners()` returns and autofill that array again before `sign()`. Otherwise the fee does not cover the signatures.
  - Delegated inner transaction (it carries `Delegate`): the delegate signs for itself, `$delegateWallet->signBatch($batch)`, without naming the account it acts for. That also holds when the inner `Account` is the outer account: the Batch still needs the delegate's entry, unless the delegate is the outer account.
  - An account with a signer list: each signer calls `signBatch($batch, $account, true)` (or names its signer address instead of `true`). Each copy carries an entry for `$account` with one `Signers` element; `combineBatchSigners()` merges them into one entry with `Signers` sorted by account ID, and refuses an account that comes back both single-signed and multi-signed. Include enough signers for the quorum; `BatchSignatures` counts every one of them.
  - The outer `tesSUCCESS` does not mean the inner transactions applied. Look up each ID from `innerTransactionIds()`: an applied one has `meta.ParentBatchID` = the Batch hash, one that was not applied returns an `ErrorResponse` with `txnNotFound`; any other error is a failed lookup, not a result.

## 8. Codec and utilities

```php
use Hardcastle\XRPL_PHP\Core\RippleBinaryCodec\BinaryCodec;
use Hardcastle\XRPL_PHP\Core\CoreUtilities;
use Hardcastle\XRPL_PHP\Utils\Utilities;

$codec = new BinaryCodec();
$hex = $codec->encode($txArray);          // canonical binary, upper case hex
$array = $codec->decode($hex);            // back to the ledger's JSON form
$codec->encodeForSigning($txArray);       // what a signature is computed over

CoreUtilities::isValidClassicAddress($address);
CoreUtilities::classicAddressToXAddress($address, $tag, false);
CoreUtilities::xAddressToClassicAddress($xAddress);   // ['classicAddress' => ..., 'tag' => ...]
Utilities::convertStringToHex('https://example.com/nft.json');  // for URI, MemoData, Domain, MPTokenMetadata
Utilities::convertHexToString($hex);
```

`Hardcastle\XRPL_PHP\Core\Ctid` builds and parses Concise Transaction Identifiers.

## 9. Other networks and custom definitions

The codec works against a `Definitions` instance; the bundled one is the XRP Ledger's (rippled 3.5.0, verbatim from a node's `server_definitions`). Another network supplies its own:

```php
use Hardcastle\XRPL_PHP\Core\RippleBinaryCodec\Definitions\Definitions;

$definitions = Definitions::fromFile('/path/to/definitions.json');   // or Definitions::fromArray($decoded)
$client = new JsonRpcClient('https://xahau.network', null, null, 3.0, $definitions);
$wallet = Wallet::fromSeed($seed, $definitions);
```

`Definitions::getInstance()` is the default; it exposes `getTransactionFlags($type)`, `getAccountSetFlags()` and `getLedgerEntryFlags($type)`. Xahau is served by `hardcastle/xahau-php`, which injects its definitions this way and adds the Xahau-only types and a client; this library carries nothing of Xahau since 3.0.0.

## 10. The objects behind the client

`JsonRpcClient` is a facade. `Autofiller`, `Submitter`, `AccountReader`, `OrderbookReader`, `FeeCalculator` and `Faucet` (all in `Hardcastle\XRPL_PHP\Client`) do the work and can be used or replaced on their own: a subclass overriding `getAutofiller()` etc. changes what every path uses. The functions in `Hardcastle\XRPL_PHP\Sugar` (`autofill`, `submit`, `submitAndWait`, `fundWallet`, `getBalances`, ...) are deprecated since 2.2.0 and delegate to these classes; `xrpToDrops` and `dropsToXrp` stay.

## Reviewing code that uses this SDK

When asked to review application code built on `hardcastle/xrpl_php`, check these before anything stylistic. Each is a defect that runs without an error and fails on the ledger or with money.

1. **Success is read from the result, not from the return.** `submitAndWait()` returns for any result that reached a validated ledger, `tec*` included; the code must test `getResult()['meta']['TransactionResult'] === 'tesSUCCESS'`. `submit()` alone is not confirmation; its `engine_result` is preliminary.
2. **Amounts are strings.** Drops as an integer string (`xrpToDrops('2.5')`), issued values as `['currency','issuer','value']` with `value` a string, MPT as `['mpt_issuance_id','value']`. A `float` or `int` anywhere in an amount, or arithmetic on amounts without `brick/math`, is a defect.
3. **Fees and sequences come from `autofill()`.** A hand-set `Fee`, `Sequence` or missing `LastLedgerSequence` means stale sequences, overpaid fees or a transaction that can never expire.
4. **Flags through the constants.** A literal like `131072` or `0x00020000` is a defect; `asf*` values go into `SetFlag`/`ClearFlag`, one per transaction, never into `Flags`.
5. **Responses are checked.** `syncRequest()` may return `ErrorResponse`; `getResult()` on it does not exist. Look for `instanceof ErrorResponse` or an equivalent guard before reading a result. When no complete response arrives (connection fails or drops, timeout, body cut off), `syncRequest()` throws a `GuzzleHttp\Exception\GuzzleException` instead, as the promise of `request()` rejects; code that must survive a dropped connection catches it. An HTTP error status from the node is not thrown, it is an `ErrorResponse` with that status.
6. **Hex fields are hex.** `URI`, `MemoData`, `MemoType`, `Domain`, `MPTokenMetadata`, `CredentialType`, `PublicKey`, `Signature` carry hex (`Utilities::convertStringToHex()` or `bin2hex()`), never the raw string.
7. **No secret leaves the process.** A seed or private key in a log, an exception message, a response, a fixture committed to the repository, or a `channel_authorize` call is a defect; `signPaymentChannelClaim()` exists so the secret stays local. Seeds come from configuration (`getenv()`), never from a literal.
8. **The right definitions for the network.** This package's default definitions are the XRP Ledger's. Code that talks to a Xahau node with them is a defect in two ways: a Xahau-only type (`SetHook`, `Invoke`, `URIToken*`, `Remit`) is not in them and encoding throws `Unknown TransactionType`; a type both networks added after the fork is in both sets on different ordinals (`MPTokenIssuanceCreate` is 54 here and 63 on Xahau) and encodes under the wrong one, without an error. Only the classic types shared since the fork are safe. Xahau code belongs on `hardcastle/xahau-php`: it injects Xahau's definitions, which fixes the encoding, and replaces the fee calculator, because a Xahau transaction's fee depends on the hooks it sets off and this package's `FeeCalculator` does not ask the node. Definitions injected by hand fix only the first half. A `Batch` is signed by the outer account with `sign()`; inner transactions of other accounts need their `signBatch()` entries merged with `combineBatchSigners()` first, and the Batch must not change after the first entry was made (the entries sign over Account, sequence value, Flags and the inner transaction IDs).
9. **Multisign order.** `Signers` sorted by the numeric value of `Account`, `SigningPubKey` empty, fee autofilled with `signersCount`.
10. **Units.** `TransferFee` is 1/1000 of a percent on MPT issuances and 1/100,000 on NFTs; `TradingFee` is 1/100,000; time fields are ripple epoch seconds (Unix time minus 946684800), not Unix time.
11. **Testnet assumptions in production code.** A hard-coded Testnet URL or faucet call, or a seed from a tutorial, in code meant for Mainnet.
12. **Delegation as designed.** A delegated transaction has `Account` = the delegating account, `Delegate` = the signer, and is signed by the delegate's wallet; signing it with the delegating account's key, or putting the delegate into `Account`, is a defect. A `DelegateSet` that grants more than the code uses (a whole `Payment` where `PaymentMint` would do) deserves a comment. An empty `Permissions` list revokes everything.

13. **A signed blob from somebody else.** Code that accepts a `tx_blob` (a payment handed over for the server to submit) verifies it with `Wallet::verifySignature()`, not with `verifyTransaction()` of its own wallet, and checks that `SigningPubKey` belongs to the account that signed: `Account` (`CoreUtilities::deriveAddress($publicKey) === $tx['Account']`, or the account's regular key from `account_info`), or, when the transaction carries `Delegate`, that delegate, whose permission for the transaction is ledger state (`account_objects` of type `delegate`). It recognises a transaction it has seen by `Account` and `Sequence` (or `TicketSequence`), not by the hash of the blob: the same signed transaction can come in several encodings with different hashes, and only one of them can ever be validated. The money has arrived when the validated result says `tesSUCCESS` and `delivered_amount` is right, not when the blob verifies.

Report each finding with file and line, what goes wrong on the ledger, and the fix in terms of this SDK's API. Do not flag style, and do not demand tests for code that has none; flag a test that asserts success without checking `TransactionResult`.

## Reference documentation

- `references/transactions.md`: every transaction model and its fields, with required/optional per rippled's format (generated).
- `references/flags.md`: every flag constant with value and meaning (generated).
- `references/methods.md`: every request class, its API method and parameters (generated).
- `references/recipes.md`: tokens and trust lines, RLUSD, MPT, NFTs, credentials and permissioned domains, AMM, payment channels, escrow, checks.
- `references/troubleshooting.md`: result codes, exceptions, Testnet quirks.

## Common pitfalls

- **Checking `submitAndWait()` for success.** It returns for any result that made it into a ledger, `tec*` included. Read `getResult()['meta']['TransactionResult']`.
- **Floats for amounts.** Use strings: `'10000000'`, `xrpToDrops('10')`, `'value' => '25.5'`.
- **`Fee` in XRP.** `Fee` is drops; let `autofill()` set it.
- **Strings where hex is expected.** `URI`, `MemoData`, `MemoType`, `Domain`, `MPTokenMetadata`, `CredentialType` are hex: `Utilities::convertStringToHex()` or `bin2hex()`.
- **Flag numbers from memory.** Use the constants; `Flags` of `AccountSet` is not where `asf*` values go, `SetFlag` is.
- **`Wallet::generate()` is not an account.** It needs the reserve on the ledger first; on Testnet use `$client->fundWallet()`.
- **Reusing a Testnet seed from a tutorial.** The Testnet is reset periodically; fund a fresh wallet instead.
- **Signing a `Batch` by hand.** Never sign an inner transaction, never set its `Fee` or `SigningPubKey` yourself: `autofill()` gives every inner transaction `tfInnerBatchTxn`, `Fee` "0", an empty `SigningPubKey` and its sequence, and the outer `Fee` for all of it. Other accounts sign the complete, autofilled Batch with `signBatch()`; any change afterwards invalidates their entries. Pass `'BatchSignatures' => n` to `autofill()` so the fee covers their signatures.
- **Signing a delegated transaction with the wrong key.** The delegate signs (`$delegate->sign($tx)`), `Account` stays the delegating account; the delegating account's key signs only its own transactions and the `DelegateSet`.
- **`syncRequest()` may return `ErrorResponse`, and throws without a complete response.** Check `instanceof` before `getResult()`; a timeout or a dropped connection is a `GuzzleException`, not an `ErrorResponse` with status 500 (that was 3.x).
- **Recognising a handed-over blob by its hash.** Several blobs with different hashes can carry the same signed transaction; key a store of seen transactions on `Account` plus `Sequence`/`TicketSequence`, and verify foreign blobs with `Wallet::verifySignature()`, not `$wallet->verifyTransaction()`.
- **Stripping fields the SDK does not know.** rippled adds fields and result variants over time; pass responses through as arrays and read what you need rather than validating them against a fixed shape.
- **Xahau with the default definitions.** Since 3.0.0 this package has no Xahau types and no Xahau definitions; use `hardcastle/xahau-php`. With the XRP Ledger's definitions, a Xahau-only type throws `Unknown TransactionType`, and a type both networks have on different ordinals (`MPToken*`, `Credential*`, `DID*`, ...) encodes under the wrong one for a Xahau node, without an error; injecting Xahau's definitions by hand still leaves the XRP Ledger fee rule, which underpays a transaction that sets off hooks.
