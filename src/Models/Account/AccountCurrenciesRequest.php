<?php declare(strict_types=1);
/**
 * XRPL-PHP
 *
 * Copyright (c) Alexander Busse | Hardcastle Technologies
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Hardcastle\XRPL_PHP\Models\Account;

use Hardcastle\XRPL_PHP\Models\BaseRequest;

/**
 * public API Methods / Account Methods
 * https://xrpl.org/account_currencies.html
 *
 * Since rippled 3.5.0 the answer comes in pages: with more trust lines than
 * fit, the result carries a `marker`, and the next request passes it back
 * with the same `limit` and the same ledger until no marker is returned.
 * A public server takes `limit` between 10 and 10,000 trust lines and
 * defaults to 10,000. Older servers ignore
 * both and answer with everything at once.
 */
class AccountCurrenciesRequest extends BaseRequest
{
    protected string $command = "account_currencies";

    public function __construct(
        protected string $account,
        protected ?string $ledgerHash = null,
        protected ?string $ledgerIndex = null,
        protected ?bool $strict = null,
        protected ?int $limit = null,
        protected ?string $marker = null
    ) {}
}