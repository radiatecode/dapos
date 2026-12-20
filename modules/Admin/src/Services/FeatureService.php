<?php

namespace DA\Admin\Services;

use DA\Admin\Enums\Features;
use DA\Admin\Exceptions\LimitExceededException;
use DA\Admin\Exceptions\SubscriptionExpiredException;
use DA\Admin\Models\Subscription;
use DA\Admin\Models\TenantUsage;
use InvalidArgumentException;

class FeatureService
{
    public function __construct(
        private UsageService $usageService,
    ) {}

    public function hasFeature(Subscription $subscription, string $code): bool
    {
        $this->assertUsable($subscription);

        if ($this->isLimitFeature($code)) {
            $hasAllocated = array_values(array_filter($subscription->limit_features, function ($feature) use ($code) {
                return $feature['feature'] === $code;
            }));

            if (empty($hasAllocated)) {
                return false;
            }

            return true;
        }

        return in_array($code, $subscription->features, true);
    }

    public function isLimitFeature(string $code): bool
    {
        $feature = Features::tryFrom($code);

        if (! $feature instanceof Features) {
            return false;
        }

        return $feature->isLimit();
    }

    public function canConsume(string $feature, int $amount = 1): bool
    {
        $this->assertPositiveAmount($amount);

        $subscription = Subscription::queries()->currentForTenant(auth()->user()->tenant_id);

        return $this->hasRemaining($subscription, $feature, $amount);
    }

    public function consume(string $feature, int $amount = 1): void
    {
        $this->assertPositiveAmount($amount);

        $subscription = Subscription::queries()->currentForTenant(auth()->user()->tenant_id);

        if (! $this->hasRemaining($subscription, $feature, $amount)) {
            throw new LimitExceededException("The plan limit for {$feature} has been reached.");
        }

        $this->usageService->increment($subscription, $feature, $amount);
    }

    public function currentUsage(string $feature): int
    {
        $subscription = Subscription::queries()->currentForTenant(auth()->user()->tenant_id);

        return $this->usageOf(auth()->user()->tenant_id, $feature);
    }

    private function usageOf(int $tenantId, string $feature): int
    {
        return TenantUsage::queries()->totalUsageForTenant($tenantId, $feature);
    }

    private function hasRemaining(Subscription $subscription, string $feature, int $amount): bool
    {
        $limitFeature = array_values(array_filter($subscription->limit_features, function ($item) use ($feature) {
            return $item['feature'] === $feature;
        }))[0];

        if ($limitFeature && $limitFeature['is_unlimited']) {
            return true;
        }

        $addonLimit = 0;

        if ($subscription->addOnItems->isNotEmpty()) {
            $featureAddon = $subscription->addOnItems->firstWhere('code', $feature);

            $addonLimit = (int) $featureAddon->quantity;
        }

        $limit = max(0, (int) $limitFeature['value'] + $addonLimit);

        return ($this->usageOf(auth()->user()->tenant_id, $feature) + $amount) <= $limit;
    }

    private function assertUsable(Subscription $subscription): void
    {
        if ($subscription->isEnded()) {
            throw new SubscriptionExpiredException;
        }
    }

    private function assertPositiveAmount(int $amount): void
    {
        if ($amount < 1) {
            throw new InvalidArgumentException('Usage amount must be at least 1.');
        }
    }
}
