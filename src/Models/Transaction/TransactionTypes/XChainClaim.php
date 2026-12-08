<?php declare(strict_types=1);
/**
 * XRPL-PHP
 *
 * Copyright (c) Alexander Busse | Hardcastle Technologies
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Hardcastle\XRPL_PHP\Models\Transaction\TransactionTypes;

use Hardcastle\XRPL_PHP\Core\RippleBinaryCodec\Types\AccountId;
use Hardcastle\XRPL_PHP\Core\RippleBinaryCodec\Types\Amount;
use Hardcastle\XRPL_PHP\Core\RippleBinaryCodec\Types\UnsignedInt32;
use Hardcastle\XRPL_PHP\Core\RippleBinaryCodec\Types\UnsignedInt64;
use Hardcastle\XRPL_PHP\Core\RippleBinaryCodec\Types\XchainBridge;

/**
 * XChainClaim transaction
 * https://xrpl.org/xchainclaim.html
 *
 * @deprecated XChainBridge (XLS-38) is obsolete since rippled 3.5.0: servers
 *   no longer vote for it, and it was never enabled on Mainnet. This model
 *   goes in the next major release; the codec keeps decoding the XChain types.
 */
class XChainClaim extends BaseTransaction
{
    protected array $transactionTypeProperties = [
        'XChainBridge' => XchainBridge::class,
        'XChainClaimID' => UnsignedInt64::class,
        'Amount' => Amount::class,
        'Destination' => AccountId::class,
        'DestinationTag' => UnsignedInt32::class,
    ];
}
