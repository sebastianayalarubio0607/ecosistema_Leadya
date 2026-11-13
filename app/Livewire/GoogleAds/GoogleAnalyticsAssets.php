<?php

namespace App\Livewire\GoogleAds;

use App\Http\Services\GoogleAnalytics\GoogleAnalyticsConnectionService;
use App\Models\GoogleAdsCredential;
use App\Models\GoogleAnalyticsProperty;
use App\Models\GoogleTagManagerContainer;
use App\Services\AccessControl\PermissionCatalog;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Throwable;

#[Layout('layouts.app')]
class GoogleAnalyticsAssets extends Component
{
    public string $notice = '';

    public function mount(): void
    {
        abort_unless(Auth::user()?->hasPermission(PermissionCatalog::PREFIX.'.google_ads_analytics_assets.ver'), 403);
    }

    public function syncAssets(GoogleAnalyticsConnectionService $service): void
    {
        abort_unless(Auth::user()?->isSuperAdmin(), 403);

        try {
            $synced = $service->syncAssets();
            $this->notice = "Recursos actualizados: {$synced['properties']} propiedades GA4 y {$synced['containers']} contenedores GTM.";
        } catch (Throwable $exception) {
            $this->addError('google_analytics', $exception->getMessage());
        }
    }

    public function render()
    {
        abort_unless(Auth::user()?->isSuperAdmin(), 403);
        $credential = GoogleAdsCredential::withoutGlobalScopes()->where('is_active', true)->orderByDesc('id')->first();

        return view('livewire.google-ads.google-analytics-assets', [
            'credential' => $credential,
            'properties' => GoogleAnalyticsProperty::withoutGlobalScopes()->with('customers:id,name')->orderBy('display_name')->get(),
            'containers' => GoogleTagManagerContainer::withoutGlobalScopes()->with('customers:id,name')->orderBy('display_name')->get(),
        ]);
    }
}
