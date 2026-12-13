<?php

namespace App\Services\ReferenceData;

use App\Models\User;
use Illuminate\Support\Facades\Route;

/**
 * The reference-data hub's sections (config/reference_data.php), filtered to what the user may open.
 */
class ReferenceDataHub
{
    /**
     * @return array<string, array<string, array{route: string, permission: string, icon: string}>>
     */
    public function visibleSections(?User $user): array
    {
        if (! $user) {
            return [];
        }

        $sections = [];
        foreach (config('reference_data.sections', []) as $section => $items) {
            $visible = array_filter($items, fn (array $item): bool => Route::has($item['route']) && $user->can($item['permission']));
            if ($visible !== []) {
                $sections[$section] = $visible;
            }
        }

        return $sections;
    }

    public function canAccess(?User $user): bool
    {
        return $this->visibleSections($user) !== [];
    }
}
