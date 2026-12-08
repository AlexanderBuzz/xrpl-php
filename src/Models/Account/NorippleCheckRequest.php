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
 * Since rippled 3.5.0 the answer comes in pages: `limit` is the most problems
 * per page, and a result with a `marker` continues when the next request
 * passes that marker back. Older servers ignore the marker.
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
        protected mixed $marker = null
    ) {}
}