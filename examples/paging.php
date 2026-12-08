<?php

require __DIR__ . '/../vendor/autoload.php';

use Codedungeon\PHPCliColors\Color;
use Hardcastle\XRPL_PHP\Client\JsonRpcClient;
use Hardcastle\XRPL_PHP\Models\Account\AccountCurrenciesRequest;
use Hardcastle\XRPL_PHP\Models\Account\NorippleCheckRequest;
use Hardcastle\XRPL_PHP\Models\BaseRequest;
use Hardcastle\XRPL_PHP\Models\ErrorResponse;
use Hardcastle\XRPL_PHP\Wallet\Wallet;

/**
 * Paging through account_currencies and noripple_check on the Testnet.
 *
 * Since rippled 3.5.0 both answer in pages: a result with a `marker` is
 * incomplete, and the next request passes the marker back. Every page is read
 * from the same ledger - the first from 'validated', the rest from the
 * ledger_index the first page reports - so the pages fit together.
 *
 * On a public server neither method takes a limit below 10, so a holder
 * opens eleven trust lines to one issuer. With limit 10, account_currencies needs two pages for
 * them, and noripple_check of the issuer as a gateway reports ten line
 * problems on the first page and one on the second; the account-level
 * Default Ripple problem comes on top, on the first page only.
 *
 * https://xrpl.org/docs/references/http-websocket-apis/api-conventions/markers-and-pagination
 */

$client = new JsonRpcClient('testnet');

print_r(Color::YELLOW . 'Funding two Testnet wallets' . Color::WHITE . PHP_EOL);
$issuer = $client->fundWallet();
$holder = $client->fundWallet();

function submit(JsonRpcClient $client, Wallet $signer, array $tx, string $label): void
{
    $signed = $signer->sign($client->autofill($tx));
    $result = $client->submitAndWait($signed['tx_blob'])->getResult();
    $resultCode = $result['meta']['TransactionResult'];
    if ($resultCode !== 'tesSUCCESS') {
        print_r(Color::RED . "{$label} failed with {$resultCode}! TxHash: " . Color::WHITE . "{$signed['hash']}" . PHP_EOL);
        exit(1);
    }
    print_r(Color::GREEN . "{$label}: " . Color::WHITE . "{$signed['hash']}" . PHP_EOL);
}

/**
 * Every page of a paged request, from one ledger.
 *
 * @param callable(?string $ledgerIndex, ?string $marker): BaseRequest $requestFor
 * @return array<int, array> the results, one per page
 */
function allPages(JsonRpcClient $client, callable $requestFor): array
{
    $pages = [];
    $ledgerIndex = 'validated';
    $marker = null;
    do {
        $response = $client->syncRequest($requestFor($ledgerIndex, $marker));
        if ($response instanceof ErrorResponse) {
            print_r(Color::RED . 'Request failed: ' . $response->getError() . Color::WHITE . PHP_EOL);
            exit(1);
        }
        $result = $response->getResult();
        $ledgerIndex = (string) $result['ledger_index'];   // every further page from this ledger
        $marker = $result['marker'] ?? null;
        $pages[] = $result;
    } while ($marker !== null);

    return $pages;
}

$currencies = ['USD', 'EUR', 'GBP', 'JPY', 'CHF', 'CAD', 'AUD', 'NZD', 'SEK', 'NOK', 'DKK'];
foreach ($currencies as $currency) {
    submit($client, $holder, [
        'TransactionType' => 'TrustSet',
        'Account' => $holder->getAddress(),
        'LimitAmount' => ['currency' => $currency, 'issuer' => $issuer->getAddress(), 'value' => '1000'],
    ], "Holder trusts the issuer for {$currency}");
}

// account_currencies, ten trust lines per page
$pages = allPages($client, fn (?string $ledgerIndex, ?string $marker) => new AccountCurrenciesRequest(
    account: $holder->getAddress(),
    ledgerIndex: $ledgerIndex,
    limit: 10,
    marker: $marker,
));
$receive = array_merge(...array_map(fn (array $page) => $page['receive_currencies'], $pages));
print_r(Color::GREEN . 'account_currencies: ' . Color::WHITE . count($pages) . ' pages, can receive ' . implode(', ', $receive) . PHP_EOL);

// noripple_check of the issuer as a gateway, ten line problems per page
$pages = allPages($client, fn (?string $ledgerIndex, ?string $marker) => new NorippleCheckRequest(
    account: $issuer->getAddress(),
    role: 'gateway',
    limit: 10,
    ledgerIndex: $ledgerIndex,
    marker: $marker,
));
print_r(Color::GREEN . 'noripple_check: ' . Color::WHITE . count($pages) . ' pages' . PHP_EOL);
foreach ($pages as $number => $page) {
    print_r('  page ' . ($number + 1) . ': ' . count($page['problems']) . ' problems, first: ' . $page['problems'][0] . PHP_EOL);
}
