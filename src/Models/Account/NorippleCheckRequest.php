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
 * https://xrpl.org/noripple_check.html
 *
 * Since rippled 3.5.0 the answer comes in pages: `limit` caps the trust-line
 * problems per page (the account's own Default Ripple problem can come on
 * top of them on the first page), and a result with a `marker` continues
 * when the next request passes that marker back, for the same ledger. A
 * public server takes `limit` between 10 and 400 and defaults to 300. Older
 * servers ignore the marker.
 */
class NorippleCheckRequest extends BaseRequest
{
    protected string $command = "noripple_check";

    public function __construct(
        protected string $account,
        protected string $role,
        protected ?bool $transactions = null,
        protected ?int $limit = null,
        protected ?string $ledgerHash = null,
        protected ?string $ledgerIndex = null,
        protected ?string $marker = null
    ) {}
}