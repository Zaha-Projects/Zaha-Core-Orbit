<?php

namespace Tests\Unit;

use App\Support\GoogleMaps;
use PHPUnit\Framework\TestCase;

/** Keyless route links for the planner (plan §9.2 options 1 + 2; D10 not needed in Phase 5). No database. */
class MovementTripMapsTest extends TestCase
{
    public function test_directions_link_has_origin_waypoints_and_destination_and_no_key(): void
    {
        $url = GoogleMaps::directionsUrl(['Amman', '32.28,35.89', 'Ajloun castle', 'Irbid']);

        $this->assertSame('https://www.google.com/maps/dir/?api=1&travelmode=driving&origin=Amman&destination=Irbid&waypoints=32.28%2C35.89%7CAjloun%20castle', $url);
        $this->assertStringNotContainsString('key=', $url);
    }

    public function test_embed_preview_is_keyless_and_lists_every_place_in_order(): void
    {
        $this->assertSame(
            'https://maps.google.com/maps?saddr=Amman&daddr=32.28%2C35.89+to:Irbid&output=embed',
            GoogleMaps::directionsEmbedUrl(['Amman', '32.28,35.89', 'Irbid'])
        );
    }

    public function test_fewer_than_two_places_give_no_link_and_blanks_are_skipped(): void
    {
        $this->assertNull(GoogleMaps::directionsUrl(['Amman']));
        $this->assertNull(GoogleMaps::directionsEmbedUrl(['Amman', '  ', null]));
        $this->assertSame('https://www.google.com/maps/dir/?api=1&travelmode=driving&origin=A&destination=B', GoogleMaps::directionsUrl(['A', '', null, 'B']));
    }

    public function test_existing_single_place_helpers_are_unchanged(): void
    {
        $this->assertSame('https://maps.google.com/maps?q=Amman&output=embed', GoogleMaps::embedUrl(null, 'Amman'));
        $this->assertSame('https://www.google.com/maps/dir/?api=1&destination=31.95%2C35.93', GoogleMaps::navigationUrl('https://www.google.com/maps/@31.95,35.93,15z'));
    }
}
