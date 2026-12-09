# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html)..

## [Unreleased]

### Added
- **`account_currencies` and `noripple_check` page through their results.**
  Since rippled 3.5.0 both answer in pages: a result with a `marker` is
  incomplete, and the next request passes the marker back.
  `AccountCurrenciesRequest` takes `limit` and `marker`, `NorippleCheckRequest`
  takes `marker` next to its `limit`. Both are new trailing parameters, so
  existing calls are unchanged; older servers ignore them. On a public server
  neither takes a `limit` below 10. `examples/paging.php` pages through both
  on the Testnet, every page from one ledger. The agent skill shows the loop,
  lists the methods that page with their smallest `limit`, and says that
  `account_tx` pages through a ledger range instead.

### Changed
- Definitions follow rippled 3.5.0; new flag classes `ConfidentialMPTHolderKeyUpdateFlags`, `LoanBrokerSetFlags` and `LoanBrokerFlags`; `EscrowCreate` and `EscrowFinish` carry the SmartEscrow fields.
- **The XChainBridge models are deprecated.** rippled 3.5.0 marks the
  XChainBridge amendment (XLS-38) and `fixXChainRewardRounding` obsolete:
  servers no longer vote for them, and neither was ever enabled on Mainnet.
  The eight `XChain*` transaction models and `XChainModifyBridgeFlags` carry
  `@deprecated` and go in the next major release. The codec keeps the
  `XChainBridge` type and the definitions keep the XChain transactions, so a
  blob from a network that has them still decodes. The generated skill
  references show the deprecation next to each class.

### Fixed
- **`noripple_check` through the client works.** `NorippleCheckResponse` had
  the request's constructor, so the client's
  `new NorippleCheckResponse($payload)` threw a `TypeError` for every answer
  since the class was added. It now has the constructor every response has.
  roave/backward-compatibility-check reports the changed constructor as a
  break; nobody could have relied on it, since the only object it built had
  no result.
- **`getTransactions()` returns the account's history.** It sent
  `ledger_index: 'validated'` by default, and rippled reads `account_tx` with
  a ledger index as that one ledger, so `$client->getTransactions($address)`
  returned only the last validated ledger's transactions: on the Testnet, none
  of an account's twelve. Without arguments it now searches every validated
  ledger the server has, as its docblock always said; `ledgerIndexMin` and
  `ledgerIndexMax` narrow the range, `ledgerIndex` or `ledgerHash` still pick
  one ledger. The same default changes in `AccountReader::getTransactions()`
  and the deprecated `Sugar\getTransactions()`. Code that passed
  `ledgerIndexMin` or `ledgerIndexMax` got the range before and gets it now;
  code that wants one ledger passes `ledgerIndex: 'validated'`.
  roave/backward-compatibility-check reports the changed default as a break.
  Each page is appended without copying the earlier ones, so a long history
  is collected in linear time.
- **`getBalances()` reads one ledger.** It read the XRP balance and every
  page of trust lines from `'validated'` separately, so on an account with
  more lines than one page holds, a ledger closing in between could mix two
  ledger versions in one result. Every request after the first now reads the
  ledger the first one reports. A `ledgerHash` names one ledger already, and
  the open ledger (`'current'`) is read as before. The same holds for
  `AccountReader::getBalances()` and the deprecated `Sugar\getBalances()`.

## [4.1.0] - 2026-11-24

### Added
- **`Wallet::verifySignature()` verifies a blob somebody else signed.** It
  checks `TxnSignature` against the transaction's `SigningPubKey`, or against a
  key passed as second argument, offline and without a wallet; the third
  argument takes the definitions for another network. Mirrors `verifySignature`
  in xrpl.js. `$wallet->verifyTransaction()` still checks against the wallet's
  own key, so it is `false` for a foreign blob, and both now throw a
  `ValidationException` for a transaction without `TxnSignature` (multi-signed
  ones included) instead of failing on an undefined index.

### Changed
- **The agent skill knows that `syncRequest()` throws without a complete
  response.** The review checklist, the pitfalls, the troubleshooting reference
  and the methods reference said only to check for an `ErrorResponse`. Since
  4.0.0 a connection failure or drop, a timeout or a body cut off throws a
  `GuzzleException` instead, and the skill now says so, together with the case
  that is unchanged: an HTTP error status from the node is an `ErrorResponse`.
- **The agent skill on verifying blobs.** Signing details name
  `verifySignature()` next to `verifyTransaction()`; a review item and a
  pitfall say that a handed-over blob is recognised by `Account` and
  `Sequence`, not by its hash, and that its `SigningPubKey` has to belong to
  `Account`, or to `Delegate` on a delegated transaction.

### Fixed
- **Signature checks accept only canonical signatures, as rippled does.** For
  secp256k1, `verifyTransaction()`, `verifyPaymentChannelClaim()` and the key
  pair services' `verify()` accepted a signature with s replaced by n - s and
  one with needless padding in its DER encoding; for Ed25519, one with S
  replaced by S + L. Each is a second blob for the same transaction with
  another hash, which rippled refuses since RequireFullyCanonicalSig (2020)
  and for Ed25519 always has. Code that verified a handed-over blob and then
  kept it by its hash took such a copy for a new transaction. Signatures this
  package produces were always canonical and still verify.

## [4.0.0] - 2026-11-15

### Added
- **brick/math 0.15 to 1.0.** `brick/math` may be `>=0.14.2 <0.21 || ^1.0`,
  and `hardcastle/buffer` moves to `^2.1`, the first release that allows
  brick/math 1.0; 0.15 to 0.20 need buffer 2.1.1, which Composer picks when
  your project holds one of them. The code uses the rounding mode names
  brick/math has had since 0.14.2 (`RoundingMode::Up`, `Ceiling`); 0.15
  removed the upper-case ones. Composer picks brick/math 1.0 unless your
  project holds an older brick/math.
- **Guzzle 8.** `guzzlehttp/guzzle` may be `^7.15.2 || ^8.0`. Guzzle 8 brings
  `guzzlehttp/psr7` 3 and `guzzlehttp/promises` 3; the promises the async
  methods return are then Promises 3 objects (same interface name). Composer
  picks Guzzle 8 unless your project holds Guzzle 7, psr7 2 or promises 2.

### Changed
- **`JsonRpcClient::syncRequest()` throws when no complete response arrives.**
  An HTTP error status from the node still becomes an `ErrorResponse` with that
  status and the body. Every transport failure - the connection fails or drops,
  a timeout hits, the body is cut off - now throws the Guzzle exception, as
  connection failures and timeouts already did and as the promise of
  `request()` already rejects. Until now some of them came back as an
  `ErrorResponse` with status 500 ("could not get response"), depending on how
  Guzzle classified them, and under Guzzle 8 a response cut off by the timeout
  was decoded as if it were complete (a `TypeError`). The classes Guzzle uses
  differ between 7 and 8; the behaviour does not. **Breaking** for code that
  handled such failures through the returned `ErrorResponse`; see MIGRATION.md.
- `FieldHeader::hash()` declares `string`, and `FieldHeader::equals()` takes
  `mixed` and returns false for anything that is not a `FieldHeader` instead of
  failing on it.
- The binary codec refuses an empty hex string and a negative field width with
  an `InvalidArgumentException` before it reaches brick/math. Both are
  malformed input the codec never produces; brick/math threw for them too,
  with its own exception.

### Removed
- **`php-ds/php-ds`.** The package no longer depends on it. The only use was
  `FieldHeader implements Ds\Hashable`; nothing in the library put a header
  into a php-ds collection, `Definitions` maps headers with plain arrays keyed
  by `FieldHeader::hash()`. php-ds 2 removed `Ds\Hashable`, so keeping the
  dependency would have pinned every project to php-ds 1. **Breaking:**
  `FieldHeader` is no longer a `Ds\Hashable`; see MIGRATION.md.

## [3.2.2] - 2026-11-12

### Fixed
- **The `brick/math` lower bound.** Since 2.2.0 the XRP and drops conversion
  calls `BigDecimal::dividedByExact()`, which brick/math added in 0.14.2, while
  `composer.json` still allowed 0.11 and up. With brick/math 0.11.0 to 0.14.1
  the conversion failed with "Call to undefined method". The constraint is now
  `>=0.14.2 <0.15`; if Composer keeps an older brick/math in your project, run
  `composer update brick/math`.

## [3.2.1] - 2026-11-09

### Changed
- **`PaymentBurn` can be delegated.** The `DelegateSet` docblock and the agent
  skill no longer warn against granting it: `fixCleanup3_4_0`, which stops a
  delegate holding `PaymentBurn` from also minting tokens, is enabled on
  Mainnet, Testnet and Devnet. On a network without that amendment the
  warning of XLS-75 still applies.

### Fixed
- **An unset account field.** A pseudo transaction such as Xahau's `Entropy`
  carries an empty `Account` on the wire. `AccountId` always read 20 bytes
  there, so decoding such a blob failed or read past the field; `''` in JSON was
  encoded as the zero account, which hashes differently. Both now follow
  rippled's `STAccount`: an empty field reads as `''` and `''` writes an empty
  field. A field length other than 0 or 20 is refused. The zero account
  `rrrrrrrrrrrrrrrrrrrrrhoLvTp` and accounts in fixed width positions (an
  issuer, a path step) are unchanged. If you passed `''` to mean the zero
  account, pass `rrrrrrrrrrrrrrrrrrrrrhoLvTp` instead, or the bytes and the hash
  change.

## [3.2.0] - 2026-11-02

### Added
- **Delegated transactions (XLS-75, PermissionDelegationV1_1).** A delegate
  sends a transaction with `Account` = the delegating account and
  `Delegate` = itself and signs it with `Wallet::sign()` like any
  transaction; `autofill()` takes the delegating account's `Sequence`, the
  delegate pays the fee. This worked already; it is now proven on the
  Testnet (`tests/Integration/DelegationTest.php`: a `DelegateSet` with a
  transaction type and a granular permission, a delegated Payment and
  AccountSet, `terNO_DELEGATE_PERMISSION` for what was not granted, revoking
  with an empty list) and shown in `examples/delegation.php`. `autofill()`
  turns a `Delegate` given as an X-address into the classic address.

### Changed
- The `DelegateSet` docblock no longer says that Permission Delegation is
  not active and that `Wallet::sign()` does not handle `Delegate`; it is
  enabled on Mainnet since 2026-10-08 and says how permissions are named,
  replaced and revoked and which types cannot be granted. The skill has a
  delegation recipe, a signing rule, a review item, a pitfall and the
  `terNO_DELEGATE_PERMISSION` and `temMALFORMED` cases.

## [3.1.0] - 2026-11-02

### Added
- **Batch autofill.** `autofill()` gives every inner transaction the
  `tfInnerBatchTxn` flag, `Fee` "0", an empty `SigningPubKey` and its
  sequence (the outer account's inner transactions follow the outer
  Sequence, or start at the account's own when the Batch uses a ticket,
  other accounts start at their own, and later ones count on past a
  preset Sequence and the tickets of an inner TicketCreate; one on a
  ticket gets Sequence 0), sets the outer fee per XLS-56 §2.2 (two base
  fees, one per BatchSigners signature, plus what each inner transaction
  would cost) and refuses what the ledger would refuse:
  no or several mode flags, fewer than two or more than eight inner
  transactions, a nested Batch, an inner fee, signing key or signature. The
  hint `'BatchSignatures' => n` sizes the fee before the entries exist and
  is removed by every `autofill()` of a Batch, also when `Fee` is set.
- **Batch signing (XLS-56, Batch V1.1).** A Batch of one account is signed
  with `Wallet::sign()` like any transaction; for inner transactions of
  other accounts, `Wallet::signBatch()` produces that account's
  `BatchSigners` entry (as the account, as the delegate of a delegated inner
  transaction, or as a signer of its signer list) and
  `Wallet::combineBatchSigners()` merges the signed copies, sorted by the
  numeric account value, the outer account's entry dropped; several signers
  of one signer list end up in one entry with their `Signers` merged and
  sorted (xrpl.js leaves such duplicates in place, which the ledger refuses).
  `BinaryCodec::encodeForSigningBatch()` is the payload every entry signs:
  `BCH\0`, the outer Account, the sequence value, Flags and the inner
  transaction IDs, then the signer suffix; `HashLedger::hashTx()` gives the
  ID of an unsigned transaction, which the inner ones are;
  `HashPrefix::BATCH`. Every payload and signature is verified against the
  xrpl.js vectors, the flow against the Testnet. `examples/batch.php`.

### Changed
- The `Batch` model, `BatchFlags` and `GlobalFlags::tfInnerBatchTxn` no
  longer say that Batch cannot be signed or is not active; Batch V1.1 is
  enabled on Mainnet since 2026-10-09. The skill's review rule, pitfall and
  troubleshooting say how a Batch is signed and what the `tem` codes of a
  wrongly built one mean.

## [3.0.0] - 2026-10-29

### Removed (breaking)
- **The Xahau transaction types and definitions.** `src/Hooks/`, with the
  twelve model classes under `Hardcastle\XRPL_PHP\Hooks\...` and
  `hooksDefinitions.json`, is gone, and `Definitions::getInstance()` no longer
  merges a Xahau set into the XRP Ledger's: the default instance is the
  bundled `definitions.json`, or the file `XRPL_PHP_DEFINITIONS_FILE_PATH`
  names, and nothing on top. The two networks reuse
  ordinals for different things, so one shared set was wrong for one of
  them; the resolution in favour of the XRP Ledger made every Xahau-only
  ordinal decode under an XRP Ledger name. Xahau is served by
  `hardcastle/xahau-php`, which injects its own definitions through the
  seam this library kept (`Definitions::fromFile()`, the `Definitions`
  parameter on `BinaryCodec`, `Wallet` and `JsonRpcClient`, the
  replaceable collaborators) and carries all fifteen Xahau-only types, the
  eleven from here plus four that had no model anywhere. See `MIGRATION.md`.
- The `xahau_mainnet` and `xahau_testnet` entries of `Networks`, and the
  retired `hooks-testnet-v2` faucet of `DefaultFaucets`. `XahauClient` in
  `hardcastle/xahau-php` resolves the Xahau short names itself.

This removal is the whole reason for the major. Everything else that was
public in 2.7.0 is unchanged; the backward-compatibility check on this
release's pull request lists exactly the removed classes and entries.

## [2.7.0] - 2026-10-07

### Added
- An Agent Skill under `skills/xrpl-php/`, installable into Claude Code, Codex
  CLI, Cursor and other agents that follow the Agent Skills standard, and as a
  Claude Code plugin from this repository. `SKILL.md` carries the core
  patterns; the references list every transaction model with its fields,
  every flag constant and every request class, generated from the code by
  `skills/build.php`, plus recipes and troubleshooting. A test fails when a
  generated file is out of date, when the hand-written files name something
  the code does not have, or when the skill claims another SDK version than
  the changelog.
- The agent skill has a section for reviewing application code built on this
  SDK: eleven checks that run without an error and fail on the ledger or with
  money, from reading success off `TransactionResult` to amounts as strings,
  flags through the constants, hex fields, secrets, the right network per type
  and multisign order, with the fix stated in terms of this API.
- `scripts/sync-definitions.php` refreshes `definitions.json` from a node's
  `server_definitions` (`--node` for another node, `--check` to only report),
  prints the node version, the digests and what each section gained or lost,
  and never edits entries. A test holds its formatting to the committed file,
  so a run without a change in substance leaves the tree clean. The
  `/xrpl-php-sync-definitions` skill for Claude Code walks through the rest: verifying
  new entries against the rippled tag, regenerating the references, updating
  the parity test and the changelog.
- The `xrpl-standards` agent skill under `.agents/skills/`: every XLS
  specification as a reference file, verbatim from XRPLF/XRPL-Standards, with
  Peersyst's index by transaction and ledger object name and its sync script.
  Committed rather than fetched, so nothing runs at install time; a weekly
  workflow opens a pull request when a specification changes upstream. The
  directory, `skills/` and `scripts/` are excluded from the Composer package.
- The `/xrpl-php-review` skill for Claude Code audits a branch's own changes
  against a protocol checklist (definitions provenance and ordinals, codec
  round trips and amount encoding, signing prefixes and key handling, models
  against their formats, flags in their three places, another network's
  definitions kept apart from the XRP Ledger's with Xahau as the case in the
  tree) and the repository's conventions, running the guard tests first and
  reporting findings without fixing anything. The checklist draws on the
  review guidelines of xrpl.js and xrpl-go, adapted to this code.
- The `/xrpl-php-release` skill for Claude Code prepares a release the way 2.5.0 and
  2.6.0 were made: changelog heading, the versions the agent skill and the
  plugin manifests carry, regenerated references, the checks, a release branch
  with its pull request, and the release notes in the house style. It never
  merges or tags. A test now holds the plugin manifests to the skill's version.
- A Testnet integration workflow: the tests in the `integration` and
  `integration-slow` groups run after every push to `main` and on request,
  one run at a time, never on pull requests. `BasicIntegrationTest` and
  `FundWalletTest` join the `integration` group; they used to run in every
  CI job and fund a wallet from the faucet each time.
- A backward-compatibility check on every pull request:
  `roave/backward-compatibility-check` at a pinned version, installed into a
  directory of its own, compares the public API with the last release tag.
  Before 3.0.0 every pull request has to pass it.
- A pull request template asking for the changelog entry, the checks and the
  test plan, and a `.claude/settings.json` that keeps an agent in this
  repository from force-pushing, pushing to `main`, hard-resetting, deleting
  branches, tagging, creating releases, merging pull requests, staging
  everything at once instead of named files, or reading credential files.

### Changed
- The repository's own skills live under `.agents/skills/`, the directory
  Codex, Cursor, Gemini CLI, GitHub Copilot and most other agents read, with
  `.claude/skills/` symlinking to them for Claude Code. One copy, every agent.
  They carry the package's name as a prefix, `xrpl-php-release`,
  `xrpl-php-sync-definitions` and `xrpl-php-review`, so they cannot collide
  with a built-in command, a user's own skill or another project's.

## [2.6.0] - 2026-09-24

### Changed
- **`definitions.json` is rippled 3.4.0** (released 2026-09-17), taken
  verbatim from what a 3.4.0 node reports through `server_definitions`, with
  the node's digest in `hash`. Against 2.5.0 the types, ledger entries,
  transaction types, flags and fixtures are unchanged; what changes is the
  field list and two result codes:
  - Four fields 2.5.0 took from ripple-binary-codec's main branch are not in
    3.4.0 and are removed: `IssuerKeyEpoch`, `AuditorKeyEpoch`,
    `IssuerKeyMirrorEpoch`, `AuditorKeyMirrorEpoch`. They come from the
    rippled development branch and could still be renumbered. The parity test
    fails if one returns.
  - The 29 Xahau Hook fields and `tecHOOK_REJECTED` leave the XRP Ledger file.
    They were a leftover of the early xrpl.js definitions, and
    `hooksDefinitions.json` carries all of them, so the merged definitions a
    `Wallet` or `BinaryCodec` uses by default still know every one of them.
    One of them changes as a result: `HookOn` was shadowed by the leftover
    (UInt64, nth 16) and now resolves to Xahau's definition (Hash256, nth 20),
    which is what a Xahau node expects in a `SetHook`.
  - `tecNO_DELEGATE_PERMISSION` is removed; rippled reserves the value 198 for
    historical data on non-production networks and no 3.4.0 node reports it.
  - The file now also carries `TRANSACTION_FORMATS` and
    `LEDGER_ENTRY_FORMATS`, the field lists per type. A new test checks every
    transaction model against its format, so a model can no longer miss a
    field the ledger knows.
- `MPTokenIssuanceSet` gains `IssuerEncryptionKey` and `AuditorEncryptionKey`
  (Confidential MPT), the one gap that check found.
- Every flag class says rippled 3.4.0; the values are unchanged since 3.3.0.

## [2.5.0] - 2026-09-22

### Added
- Flag constants. Every `tf`, `asf` and `lsf` flag rippled 3.3.0 defines is a
  class constant under the name rippled and xrpl.js use: one class per
  transaction type in `Models\Transaction\Flags` (`PaymentFlags`,
  `OfferCreateFlags`, `TrustSetFlags`, `NFTokenMintFlags`, ...), `GlobalFlags`
  for the two flags every type accepts, `AccountSetAsfFlags` for `SetFlag` and
  `ClearFlag`, and one class per ledger entry type in `Models\Ledger\Flags`
  (`AccountRootFlags`, `RippleStateFlags`, `OfferFlags`, ...). Each class also
  answers `has($flags, $flag)`, `parse($flags)` (the names set in a value read
  from the ledger) and `all()`. See `docs/flags.md`.
- `definitions.json` carries the flag tables of rippled 3.3.0
  (`TRANSACTION_FLAGS`, `ACCOUNT_SET_FLAGS`, `LEDGER_ENTRY_FLAGS`), verified
  against `TxFlags.h` and `LedgerFormats.h`, and `Definitions` exposes them
  through `getTransactionFlags()`, `getAccountSetFlags()` and
  `getLedgerEntryFlags()`. Definitions injected for another network may leave
  the tables out; the accessors then return an empty array.
- Payment channel claims are signed and verified locally.
  `Wallet::signPaymentChannelClaim($channelId, $amountDrops)` returns the
  signature a `PaymentChannelClaim` carries, and
  `Wallet::verifyPaymentChannelClaim($channelId, $amountDrops, $signature,
  $publicKey)` checks one, both without a node - the only way to stream
  claims at any rate, and the secret never leaves the process. Until now the
  library only had the RPC wrappers `ChannelAuthorizeRequest`, which has to be
  sent the secret, and `ChannelVerifyRequest`. Underneath,
  `BinaryCodec::encodeForSigningClaim()` produces the signing payload (prefix
  `CLM\0`, channel ID, amount as UInt64) and `HashPrefix` gained
  `PAYMENT_CHANNEL_CLAIM`. Amounts are drops, as in xrpl.js'
  `authorizeChannel()`. Verified against the xrpl.js vectors for both key
  types and against rippled's `channel_verify`. Example:
  `examples/payment-channel.php`.

### Changed
- `definitions.json` matches rippled 3.3.0. It gains the `Sponsorship` ledger
  entry, the seven transaction types of Sponsorship (`SponsorshipSet`,
  `SponsorshipTransfer`) and Confidential MPT (`ConfidentialMPTConvert`,
  `ConfidentialMPTConvertBack`, `ConfidentialMPTMergeInbox`,
  `ConfidentialMPTSend`, `ConfidentialMPTClawback`), six result codes and 45
  fields. The codec encodes and decodes all of them; model classes follow once
  the amendments are active on Mainnet, as for Vault and Loan.
  `ConfidentialOutstandingAmount` is rendered in base 10 like the other MPT
  amounts. Two of the new result codes, `tefBAD_PATH_COUNT` and
  `tefNO_DST_PARTIAL`, share their value with a Xahau code; the XRP Ledger name
  wins, as for every other collision.
- **`MutableFlags` is now `ImmutableFlags`.** rippled 3.3.0 renamed the field
  (same ordinal, so the encoding is unchanged), and `MPTokenIssuanceCreate` and
  `MPTokenIssuanceSet` follow. A transaction still carrying `MutableFlags` is
  rejected with "Field MutableFlags not found in definitions" instead of being
  encoded under a name no node accepts. DynamicMPT is not active on Mainnet, so
  no submitted transaction can have depended on the old name.
- `Batch` and `DelegateSet` now say in their docblocks what they are: models
  that decode a transaction found in the ledger and mirror `definitions.json`,
  not support for building one. Batch V1.1 (rippled 3.3.0) requires the
  `tfInnerBatchTxn` flag on every inner transaction, a signing payload that
  binds the outer account and an enforced signer order, none of which
  `Wallet::sign()` does; a Batch signed here is well formed and fails at the
  node. The signing helper follows once the amendment is active on Mainnet.
- The examples use the flag constants instead of defining their own.
- The default branch is `main`. GitHub redirects the old `master` links; the
  two in the documentation now point at `main` directly, and the documentation
  index names the MIT license the project has carried since 2.2.0, not ISC.

## [2.4.0] - 2026-09-02

### Changed
- Requires `hardcastle/buffer` `^2.0`. The one breaking change of that release,
  the now private `Buffer::$length`, is not used here, and none of its six
  behaviour fixes is reachable from this code: every `slice()` past the end of a
  buffer is guarded by a length check, no `toInt()` sees more than eight bytes,
  no `concat()` passes a total length, and Buffer's own `read*()`/`write*()`
  accessors are never called. Code of yours that reads `->length` on a `Buffer`
  this library handed it needs `getLength()` instead - that method has existed
  since Buffer 1.0, so the change is compatible with both majors. 2.0 holds its
  bytes in a string rather than an `SplFixedArray`, which makes decoding a
  transaction roughly a third faster on its own.
- Serialization builds its buffers with `Buffer::concat()` instead of merging
  the byte arrays behind them. `BytesList::toBytes()`, which every serialized
  field passes through, `Amount::fromJson()` and `AddressCodec::encodeXAddress()`
  each went through `toArray()` and `array_merge()` to concatenate bytes the
  buffer can concatenate directly, and `BinaryParser::readUIntN()` unpacked and
  rebuilt the buffer it had just read. The encodings are unchanged, byte for
  byte.

### Fixed
- The binary codec dropped the `ObjectEndMarker` of a nested object unless that
  object happened to be the last field of its parent. `StObject::fromJson()`
  wrote the marker once, after its loop, guarded by whichever field instance the
  loop had left behind. Fields are serialized in canonical order, so a nested
  object is last only as long as no field of a higher numbered type follows it -
  and where one does, the parser reads that field back as part of the nested
  object. Transaction metadata is the case on the XRP Ledger: every
  `ModifiedNode` carrying both `PreviousFields` and `FinalFields` encoded the
  second inside the first. `fromParser()` already wrote the marker per field,
  and `fromJson()` now does the same. Encodings that were correct before are
  unchanged, byte for byte.
- `Ctid` accepted a hex string of any length and, since Buffer 2.0 returns an
  empty buffer where 1.x threw, would have answered `getTransactionIndex()` with
  `0` for an input too short to hold one. The constructor now requires the
  sixteen hexadecimal characters a CTID has.

## [2.3.0] - 2026-08-26

### Added
- `JsonRpcClient` exposes its collaborators through `getAutofiller()`,
  `getSubmitter()`, `getAccountReader()`, `getOrderbookReader()`,
  `getFeeCalculator()` and `getFaucet()`. A subclass overrides one of them to
  substitute its own, and the replacement reaches every path that uses it -
  including the indirect ones, where `Submitter` and `Autofiller` used to
  construct collaborators of their own.

## [2.2.0] - 2026-08-25

### Added
- Object form of the Sugar functions: `Autofiller`, `Submitter`, `AccountReader`,
  `OrderbookReader`, `FeeCalculator` and `Faucet` hold the client instead of taking
  it as a first argument. `JsonRpcClient` delegates to them and no longer imports a
  function from `Sugar`.
- `JsonRpcClient::autofill()` accepts `$signersCount`, which the multi-signing fee
  path needed but could not be reached from the client.
- `RpcMethodResponse`, a mock that serves rippled responses keyed by JSON-RPC method.
  The previous mock routed by URL path, which the client never varies, so nothing
  reaching rippled through the normal code path could be mocked.
- Tests: `FeeCalculationTest`, `SubmitTest`, `MathUtilitiesTest` and
  `SubmitAndWaitTest`. The last one runs against the Testnet, carries the group
  `integration-slow` and is excluded in CI; run it with
  `vendor/bin/phpunit --group integration-slow`.
- A Psalm baseline plus a configuration suited to a library, and Psalm in CI.

### Fixed
- `Sugar\getSignedTx()` returned the `tx_blob`/`hash` envelope of `Wallet::sign()`
  while every caller expects a transaction array, so `submit()` and `submitAndWait()`
  always failed with "Transaction must be signed" when given an unsigned transaction
  and a wallet - the reason both take a `$wallet` at all.
- The AccountDelete blocker check never ran, being guarded by
  `!isset($tx['TransactionType'])` rather than a comparison against AccountDelete,
  and would not have fired either, counting blockers as `$objects['length']` - a
  JavaScript idiom that is an undefined key in PHP.
- `DROPS_PER_XRP` was the float `1000000.0`, and `base_fee_xrp` arrives from rippled
  as a JSON number; both reached brick/math as floats.
- `MathUtilities` used `BigDecimal::getIntegralPart()` and `getFractionalPart()`,
  which brick/math 0.15 removes and 0.16 reintroduces with a different meaning.
  `exactlyDividedBy()` is renamed to `dividedByExact()`. The test suite runs without
  deprecations again.
- `AccountOffersResponse` imported `BaseRequest` while extending `BaseResponse`, so
  the class could not be autoloaded at all.
- `docker-compose.linux.yml` mounted `php.ini` twice and `xdebug.ini` not at all.

### Changed
- `JsonRpcClient::autofill()` no longer takes the transaction by reference. It was
  never written through, and the reference only forced callers to assign the array
  to a variable first. Existing calls keep working.
- The Sugar functions are marked `@deprecated` and delegate to the classes above.
  They emit no runtime warning yet; that follows once the object form has settled.
- `containers/php/` becomes `docker/`, and the three compose files become one.
  The platform differences move into `.env` (`DOCKER_UID`, `DOCKER_GID`) and an
  `extra_hosts` entry, so the same `xdebug.ini` works on Linux and macOS.
  `xdebug-mac.ini` and `xdebug-linux.ini` are gone; no compose file mounted them.
- `examples/custom_currency_codes.php` and `examples/xrpBalance.php` are renamed to
  kebab-case, matching every other example.
- Documentation: every class now has a description, and the share of documented
  public methods rises from 18 to 47 per cent. The contract the 29 serialized types
  share is described once on `SerializedType` rather than repeated per subclass.

### Removed
- The dead stubs `Sugar\formatBalances()`, `Sugar\getUpdatedBalance()` and
  `Sugar\getHttpOptions()`. Two of them raised a `TypeError` when called; none was
  referenced.

## [2.1.0] - 2026-08-24

### Added
- The binary codec works against definitions handed in from outside, so a package
  for another network can supply its own `definitions.json`. `Definitions::fromArray()`
  and `Definitions::fromFile()` build such a set, and `BinaryCodec`, `BinaryParser`,
  `Wallet` and `JsonRpcClient` all take an optional `Definitions` instance. Omitting
  it keeps the bundled XRP Ledger definitions, so existing code is unaffected.
  The definitions travel through the whole encode and decode, including nested
  objects and arrays, and never touch the shared default instance - one process can
  talk to both networks at once.
- `HashLedger::hashSignedTx()`, `Sugar\getLastLedgerSequence()` and
  `Sugar\isAccountDelete()` take an optional `Definitions` instance as well, and
  the call sites pass the ones of the client or wallet in hand.
- README section "Using your own definitions".

### Fixed
- `Wallet::sign()` encoded against the wallet's definitions but hashed the result
  through the default ones. Hashing decodes the blob to verify a signature is
  present, and decoding resolves every field, so signing a transaction carrying a
  field only the injected definitions know threw inside `sign()`.
- `HashLedger::hashSignedTx()` produces the hashed blob itself when handed an
  array. With the wrong definitions that yields a different blob and therefore a
  wrong hash, with nothing to indicate it.

## [2.0.0] - 2026-08-24

Brings the library to parity with rippled 3.3.0 / ripple-binary-codec 5.0.0. The
binary codec is now verified against the official `codec-fixtures.json` of
xrpl.js (34 transactions and 261 ledger objects, all encoding to the exact
reference binary and decoding back to the reference JSON).

### Fixed
- **XChain transactions could not be serialized at all.** `SerializedType::getTypeByName()`
  registered the bridge type as `XchainBridge`, while `definitions.json` spells it
  `XChainBridge`, so all eight XChain transaction types failed with
  `unsupported type XChainBridge`.
- **AMM transactions were silently serialized as Payments.** The model classes were
  named `AmmBid`, `AmmCreate`, … instead of `AMMBid`, `AMMCreate`, …, and an unknown
  transaction type name was cast to the ordinal `0`. They are renamed, and an
  unknown `TransactionType`, `LedgerEntryType`, `TransactionResult` or
  `PermissionValue` now raises an exception instead of falling back to `0`.
- **Xahau definitions shadowed XRPL definitions.** `hooksDefinitions.json` was merged
  with `array_merge`, so Xahau entries overwrote mainline entries that share an
  ordinal. Decoding produced `URITokenCreateSellOffer` for `XChainCreateBridge`,
  `ObjectID` for `AMMID`, `OfferID` for `DomainID`, `EscrowID` for `VaultID`,
  `Blob` for `DIDDocument` and `HookNamespaces` for `CredentialIDs`. Xahau entries
  are now only added where the XRP Ledger has no entry of that name.
  Encoding Xahau transactions is byte for byte unaffected. Decoding stays ambiguous
  for the ordinals both networks use: `URITokenMint`, `URITokenBurn`, `URITokenBuy`,
  `URITokenCreateSellOffer` and `URITokenCancelSellOffer` now decode to their XRPL
  counterparts (`XChainAddClaimAttestation`, `XChainAddAccountCreateAttestation`,
  `XChainModifyBridge`, `XChainCreateBridge`, `DIDSet`), and the Xahau `Blob` field
  decodes as `DIDDocument`. Only a network aware `Definitions` instance can resolve
  this; the previous behaviour resolved it the other way around and broke the XRPL.
- `Vector256::toJson()` returned a JSON encoded string instead of an array, so every
  ledger object with `Indexes`, `Hashes` or `Amendments` decoded incorrectly.
- `UnsignedInt64::fromJson()` parsed its input as base 10, which made hex values such
  as the `AssetPrice` of an `OracleSet` throw a `NumberFormatException`.
- Token amounts were rendered with a trailing `.0` (`"10000.0"` instead of `"10000"`).
- `NFTokenCreateOffer` declared `NFTokenId`, which does not exist in `definitions.json`;
  the field is `NFTokenID`. Creating an NFT offer was impossible either way.
- `PaymentChannelCreate` declared `ChancelAfter` instead of `CancelAfter`.
- `CheckChancel` is renamed to `CheckCancel`, which makes the class autoloadable and
  the transaction type usable.
- `AMMDelete` declared `Amount`/`Amount2` instead of `Asset`/`Asset2`, `AMMWithdraw`
  declared `LPTokenOut` instead of `LPTokenIn`, and `AMMDeposit` was missing `TradingFee`.
- `"Path"` was mapped to `Issue::class` in the type map.
- The Devnet JSON-RPC endpoint in `Networks` used the `wss://` scheme.
- `autofill()` did not know that `AMMCreate` pays one owner reserve as its
  transaction cost instead of the network fee, so every AMMCreate was rejected with
  `telINSUF_FEE_P`. The owner reserve is now used for `AccountDelete` and
  `AMMCreate` alike, and `maxFeeXrp` no longer caps it.
- The `EscrowFinish` fee calculation computed the fulfillment size as
  `strlen($tx['Fulfillment'] / 2)` instead of `strlen($tx['Fulfillment']) / 2`. The
  hex string was cast to a number, so the size was always 1 and the fee too low.

### Added
- **MPTokensV1** (live on Mainnet): `MPTokenIssuanceCreate`, `MPTokenIssuanceDestroy`,
  `MPTokenIssuanceSet`, `MPTokenAuthorize`. `Amount` and `Issue` now serialize MPT
  values (`{"mpt_issuance_id": …, "value": …}`).
- **Credentials** (live on Mainnet): `CredentialCreate`, `CredentialAccept`,
  `CredentialDelete`, plus `CredentialIDs` on `Payment`, `AccountDelete`,
  `EscrowFinish` and `PaymentChannelClaim`, and `AuthorizeCredentials` /
  `UnauthorizeCredentials` on `DepositPreauth`.
- **PermissionedDomains** (live on Mainnet): `PermissionedDomainSet`,
  `PermissionedDomainDelete`.
- **PermissionedDEX** (live on Mainnet): `DomainID` on `OfferCreate` and `Payment`.
- **AMMClawback** and **NFTokenModify** (both live on Mainnet).
- **Batch** and **DelegateSet** (amendments not yet enabled on Mainnet). `DelegateSet`
  accepts granular permission names such as `AccountDomainSet` as well as transaction
  level permissions.
- New serialized types `Hash192` (for `MPTokenIssuanceID` and `ShareMPTID`) and
  `Number` (STNumber, the 12 byte mantissa/exponent type used by the Vault and
  Lending Protocol objects).
- Missing common fields `NetworkID` and `Delegate` on `BaseTransaction`.
- Missing fields on existing models: `Clawback.Holder`, `NFTokenMint.Amount`/
  `Destination`/`Expiration`, `XChainClaim.DestinationTag`,
  `XChainAddAccountCreateAttestation.XChainAccountCreateCount`/`SignatureReward`.
- Tests: `CodecFixturesTest` (conformance against the xrpl.js reference fixtures),
  `TransactionRoundtripTest` (encode/decode and signing for every affected type),
  `LedgerObjectFixturesTest` (the new ledger object types, captured from Testnet
  because the reference fixtures predate the amendments), `DefinitionsMergeTest`
  (pins that Xahau definitions never shadow mainline ones), `NumberTest`,
  `Hash192Test` and MPT amount cases in `AmountTest`.
- Examples `examples/mptoken.php`, `examples/permissioned-domain.php`,
  `examples/amm-clawback.php` and `examples/nftoken-modify.php`. All four were run
  against Testnet; every transaction returned `tesSUCCESS`.

### Security
- The `guzzlehttp/guzzle` constraint `^7.4` allowed every release from 7.4.0 up to
  7.15.1, all of which carry open advisories - among them CVE-2026-69246 (high,
  noncanonical hosts bypassing host-based checks), fixed in 7.15.2. Consumers
  resolving the dependency tree could therefore end up on a vulnerable version.
  The constraint is raised to `^7.15.2`, the first release fixing all of them.
  `composer audit` is clean against the resulting tree.

### Changed
- `composer.json` declares `"php": "^8.2"`. It only had `config.platform`, which is
  a development setting and does not constrain installs. 8.2 is what CI tests.
- `brick/math` is narrowed from `>=0.11 <0.18` to `>=0.11 <0.15`. The library uses
  `BigDecimal::getIntegralPart()` and `getFractionalPart()`, which 0.15 removes and
  0.16 reintroduces with different semantics. Resolution is unchanged in practice,
  because `hardcastle/buffer` already caps brick/math at `^0.14` - the old upper
  bound claimed a compatibility that does not exist.
- **Breaking:** the JSON representation of a `UInt64` is now a 16 character hex
  string, as rippled and the reference SDKs produce it, instead of a decimal string.
  Fields `MaximumAmount`, `OutstandingAmount`, `MPTAmount` and `LockedAmount` stay
  base 10. `UnsignedInt64::fromJson()` expects hex; use `UnsignedInt64::fromBase10()`
  for decimal input.
- **Breaking:** the AMM model classes are renamed from `Amm*` to `AMM*`. The old
  names never produced a valid AMM transaction.
- `Sugar\fetchAccountDeleteFee()` is deprecated in favour of
  `Sugar\fetchOwnerReserveFee()`; the fee is not specific to AccountDelete. The old
  function delegates to the new one and keeps working.
- `definitions.json` is synchronized with ripple-binary-codec 5.0.0: added the fields
  `ReferenceHolding`, `TakerGetsMPT` and `TakerPaysMPT`, the results `temBAD_MPT` and
  `terLOCKED`, and renamed the types `UInt384`/`UInt512` to `Hash384`/`Hash512`.

### Notes
- `SingleAssetVault` and `LendingProtocol` are not enabled on Mainnet, so the
  `Vault*` and `Loan*` transaction models are deliberately not implemented yet. The
  codec supports their field types (`Number`, `Hash192`, MPT `Issue`), which is why
  the reference `VaultCreate` fixture passes.
- The two fee fixes above are not covered by a unit test: the fee path needs mocked
  `fee`, `server_state`, `account_info` and `ledger` responses, and the existing mock
  server routes by HTTP path rather than by RPC method. Both were verified against
  Testnet instead - the validated AMMCreate carries `Fee: 200000`, the owner reserve.
- The `ledgerData` group of the reference fixtures covers ledger headers, which this
  library does not model; it is excluded from the conformance test.

## [1.1.0] - 2026-03-09
### Added
- **Xahau/Hooks Support**:
  - Expanded `hooksDefinitions.json` with missing Xahau fields: `NetworkID`, `GovernanceFlags`, `Amount2`, `RewardAccumulator`, `RewardLgrFirst`, `RewardLgrLast`, `ImportSequence`, `ActiveAccounts`.
  - New transaction models: `GenesisMint`, `Import`, `ClaimReward`, `UNLReport`.

## [1.0.0] - 2026-03-09
### Added
- **Xahau/Hooks Support**:
    - Dedicated directory for Xahau-specific models: `src/Hooks/Models/Transaction/TransactionTypes/`.
    - New transaction models: `TicketCancel`, `URITokenMint`, `URITokenBurn`, `URITokenBuy`, `URITokenCreateSellOffer`, `URITokenCancelSellOffer`, `SetHook`, `Invoke`.
    - Automatic merging of Xahau-specific definitions from `hooksDefinitions.json`.
- **New Core XRPL Transaction Types**:
    - XChain (Cross-Chain Bridges): `XChainCreateBridge`, `XChainCommit`, `XChainClaim`, `XChainAccountCreateCommit`, `XChainAddAccountCreateAttestation`, `XChainAddClaimAttestation`, `XChainCreateClaimID`, `XChainModifyBridge`.
    - DID (Decentralized Identity): `DIDSet`, `DIDDelete`.
    - Oracles: `OracleSet`, `OracleDelete`.
- **New Serialized Types**:
    - Signed Integers: `Int32` and `Int64` (using 2's complement).
    - Large Bit-Width Unsigned Integers: `UInt96`, `UInt192`, `UInt384`, `UInt512`.
- **Enhanced Sugar Functions**:
    - `getBalances`: Now fetches both XRP and IOU balances with pagination support.
    - `getTransactions`: Fetches account history using `account_tx`.
    - `getOrderbook`: Helper for fetching formatted bids and asks.
    - `getFeeXrp`: Helper to calculate current network fees with cushion.
- **Testing**: Added `TransactionTypesTest.php` and `SignedIntTest.php` for comprehensive verification of new types.

### Changed
- **Modernization**:
    - Upgraded minimum PHP version requirement to `^8.2`.
    - Updated `Dockerfile` to use `php:8.2.27-fpm-alpine`.
    - Updated GitHub Actions `unit_test.yml` to run on PHP 8.2.
    - Performed project-wide refactoring using Rector (Constructor Property Promotion, Readonly properties).
- **Binary Codec**:
    - Replaced fragile MD5-based field lookup with a stable `$typeCode:$fieldCode` mapping.
    - Added strict input validation to `BinaryCodec::decode` to prevent misinterpretation of hex-encoded JSON.
- **Project Structure**:
    - Moved Xahau/Hooks specific logic to dedicated `src/Hooks` namespace.
    - Updated `composer.json` to include new sugar function files in the autoloader.

### Fixed
- **Deprecation Warnings**: Explicitly marked nullable parameters in `JsonRpcClient` to satisfy PHP 8.4+ requirements.
- **Type Correction**: Fixed `NFTokenMinter` field in `AccountSet` transaction to use `AccountId` instead of `Blob`.
- **Error Handling**: Improved error messages when field headers

## [0.10.0] - 2025-08-11
### Added
- USDC added to stablecoin support

### Changed
- RLUSD stablecoin method signature changed (was: `Stablecoin::getRLUSDAAmount`, now: `Stablecoin::RLUSD::getAmount`)
