<?php declare(strict_types=1);
/**
 * XRPL-PHP
 *
 * Copyright (c) Alexander Busse | Hardcastle Technologies
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Hardcastle\XRPL_PHP\Models\Transaction\Flags;

use Hardcastle\XRPL_PHP\Models\Common\FlagSet;

/**
 * Flags of the LoanBrokerSet transaction.
 *
 * Values are those of rippled 3.5.0 (TxFlags.h); combine them with |.
 * The flag comes with LendingProtocolV1_2, which rippled 3.5.0 does not
 * support; Lending Protocol is not active on Mainnet at the time of writing.
 * https://xrpl.org/loanbrokerset.html
 */
final class LoanBrokerSetFlags
{
    use FlagSet;

    /** Create the broker as private; an existing broker rejects it (temINVALID). */
    public const tfLoanBrokerPrivate = 0x00010000;
}
