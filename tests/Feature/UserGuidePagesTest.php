<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Guides\GuideLibrary;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * In-app user guides (/dashboard/guides): every chapter of every guide renders on its own page from its Markdown file,
 * with a back button, working chapter, cross-guide and image links, and no path escape through the image route.
 */
class UserGuidePagesTest extends TestCase
{
    use RefreshDatabase;

    private function user(): User
    {
        return User::factory()->create(['status' => 'active']);
    }

    public function test_guests_read_every_page_without_logging_in(): void
    {
        $library = app(GuideLibrary::class);
        $this->get(route('guides.index'))->assertOk()
            ->assertSee('href="'.route('login').'"', false)
            ->assertDontSee('id="appSidebar"', false);

        foreach (array_keys($library->guides()) as $key) {
            $this->get(route('guides.show', $key))->assertOk()->assertSee('data-guide-back', false);
            foreach ($library->chapters($key) as $chapter) {
                $this->get(route('guides.chapter', [$key, $chapter['slug']]))->assertOk()
                    ->assertSee('data-guide-back', false)
                    ->assertDontSee('id="appSidebar"', false);
            }
        }

        $image = collect(glob(base_path('docs/user-guide/images/*/*.png')))->first();
        $this->get(route('guides.image', ['movement', substr($image, strlen(base_path('docs/user-guide/images/')))]))->assertOk();
        $this->get('/dashboard/guides/events/images/../../../.env')->assertNotFound();

        $this->assertGuest();
    }

    public function test_logged_in_users_keep_the_site_layout(): void
    {
        $this->actingAs($this->user())->get(route('guides.index'))->assertOk()->assertSee('id="appSidebar"', false);
    }

    public function test_every_chapter_of_every_guide_renders_with_a_back_button_and_resolved_links(): void
    {
        $user = $this->user();
        $library = app(GuideLibrary::class);
        $guides = $library->guides();
        $this->assertSame(['events', 'evaluation', 'movement'], array_keys($guides));

        $index = $this->actingAs($user)->get(route('guides.index'))->assertOk();
        foreach (array_keys($guides) as $key) {
            $index->assertSee('href="'.route('guides.show', $key).'"', false);
        }

        foreach ($guides as $key => $guide) {
            $contents = $this->actingAs($user)->get(route('guides.show', $key))->assertOk()
                ->assertSee('data-guide-back', false)
                ->assertSee('href="'.route('guides.index').'"', false);

            foreach ($library->chapters($key) as $chapter) {
                $contents->assertSee('href="'.route('guides.chapter', [$key, $chapter['slug']]).'"', false);

                $html = $this->actingAs($user)->get(route('guides.chapter', [$key, $chapter['slug']]))->assertOk()
                    ->assertSee('data-guide-back', false)
                    ->assertSee('href="'.route('guides.show', $key).'"', false)
                    ->getContent();

                // No raw Markdown links survive: chapter links became chapter pages and images the image route.
                $this->assertDoesNotMatchRegularExpression('/(href|src)="[^"]*\.md(#[^"]*)?"/', $html, "{$key}/{$chapter['slug']}");
                $this->assertStringNotContainsString('src="images/', $html, "{$key}/{$chapter['slug']}");
            }
        }
    }

    public function test_images_are_served_from_the_guide_folder_only(): void
    {
        $user = $this->user();
        $image = collect(glob(base_path('docs/events-user-guide/images/*/*.png')))->first();
        $this->assertNotNull($image);
        $relative = substr($image, strlen(base_path('docs/events-user-guide/images/')));

        $this->actingAs($user)->get(route('guides.image', ['events', $relative]))->assertOk();
        $this->actingAs($user)->get('/dashboard/guides/events/images/../index.md')->assertNotFound();
        $this->actingAs($user)->get('/dashboard/guides/events/images/../../../.env')->assertNotFound();
        $this->actingAs($user)->get(route('guides.chapter', ['events', 'missing-chapter']))->assertNotFound();
        $this->actingAs($user)->get(route('guides.show', ['nope']))->assertNotFound();
    }

    public function test_cross_guide_links_open_the_other_guide_chapter(): void
    {
        $html = $this->actingAs($this->user())->get(route('guides.chapter', ['evaluation', 'index']))->assertOk()->getContent();
        $this->assertStringContainsString('href="'.route('guides.chapter', ['events', '02-bazaars-review']), $html);
    }
}
