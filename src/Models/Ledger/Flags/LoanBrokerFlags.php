<?php declare(strict_types=1);
/**
 * XRPL-PHP
 *
 * Copyright (c) Alexander Busse | Hardcastle Technologies
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Hardcastle\XRPL_PHP\Models\Ledger\Flags;

use Hardcastle\XRPL_PHP\Models\Common\FlagSet;

/**
 * Flags of the LoanBroker ledger entry.
 *
 * Values are those of rippled 3.5.0 (LedgerFormats.h); combine them with |.
 * The flag comes with LendingProtocolV1_2, which rippled 3.5.0 does not
 * support; Lending Protocol is not active on Mainnet at the time of writing.
 * https://xrpl.org/loanbroker.html
 */
final class LoanBrokerFlags
{
    use FlagSet;

    /** The loan broker is private. */
    public const lsfLoanBrokerPrivate = 0x00010000;
}
