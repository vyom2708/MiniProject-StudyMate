<?php

namespace App\Services\Ai;

use App\Enums\MaterialStatus;
use App\Exceptions\Ai\AiRequestRejected;
use App\Models\Material;
use App\Models\User;
use App\Services\Ai\Contracts\AiProvider;

/**
 * Checks shared by every AI generation, before any AI call: material ready,
 * AI configured, daily quota, cooldown.
 */
class AiRequestGate
{
    public function __construct(
        private readonly AiProvider $provider,
        private readonly AiQuota $quota,
    ) {}

    /**
     * @throws AiRequestRejected
     */
    public function ensureMaterialReady(Material $material): void
    {
        if ($material->status !== MaterialStatus::Ready) {
            throw new AiRequestRejected(
                $material->status === MaterialStatus::Failed
                    ? 'Text extraction failed for this material, so there is nothing for the AI to work with.'
                    : 'This material is still being processed. Try again when it is ready.',
                409,
                'material_not_ready',
            );
        }
    }

    /**
     * Check configuration, quota and cooldown, then start the cooldown.
     *
     * @param  callable(MaterialInput): int  $estimate  AI calls the generation needs
     *
     * @throws AiRequestRejected
     */
    public function reserve(User $user, Material $material, callable $estimate): void
    {
        if (! $this->provider->isConfigured()) {
            throw new AiRequestRejected('AI features are not set up on this server yet.', 503, 'not_configured');
        }

        $this->quota->ensureAllowed($user, max(1, $estimate(MaterialInput::fromMaterial($material))));
        $this->quota->startCooldown($user);
    }
}
