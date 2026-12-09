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
 * Flags of the ConfidentialMPTHolderKeyUpdate transaction; one per
 * transaction, they select its mode.
 *
 * Values are those of rippled 3.5.0 (TxFlags.h).
 * ConfidentialMPTKeyRotation (XLS-99) is not supported by rippled 3.5.0.
 */
final class ConfidentialMPTHolderKeyUpdateFlags
{
    use FlagSet;

    /** Re-encrypt the confidential balances under a new holder key. */
    public const tfHolderKeyRotation = 0x00010000;

    /** Register a new key for the issuer to complete a recovery with. */
    public const tfHolderKeyRecovery = 0x00020000;

    /** Withdraw a pending recovery key. */
    public const tfCancelRecovery = 0x00040000;
}
