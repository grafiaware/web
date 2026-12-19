<?php

declare(strict_types=1);

namespace Deploy\Plan;

/**
 * Režim sync-delete po sestavení CLI flagů a typu prostředí.
 */
enum SyncDeleteMode: string
{
    /** Sync-delete vypnutý — jen upload. */
    case Off = 'off';

    /** Vypíše kandidáty na smazání, nic nemaže. */
    case DryRun = 'dry-run';

    /** Čeká na explicitní potvrzení (produkční default). */
    case ConfirmRequired = 'confirm-required';

    /** Skutečné mazání orphanů. */
    case Execute = 'execute';
}
