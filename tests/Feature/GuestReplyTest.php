<?php

namespace Tests\Feature;

use App\Models\Guest;
use App\Models\ReplyMeta;
use App\Models\Rsvp;
use App\Models\Setting;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

/** Accueil, formulaire de réponse, lien de modification (portage de tests/test_app.py). */
class GuestReplyTest extends TestCase
{
    public function test_home_assets_and_explicit_timezone(): void
    {
        $response = $this->get('/');
        $response->assertOk();
        $html = $response->getContent();
        $this->assertStringContainsString('2027-07-03T18:00:00+02:00', $html);
        $this->assertStringContainsString('3 juillet 2027 à 18:00', $html);
        $this->assertStringContainsString('google.com/maps/search', $html);
        $this->assertStringContainsString('/evenement.ics', $html);
        $this->assertStringContainsString('property="og:title"', $html);
        $this->assertStringContainsString('/static/og-default.png?v=', $html);
        $this->assertStringContainsString('mascots/eponge.svg', $html);
        $this->assertStringNotContainsString('src="/static/characters/bob.png', $html);
        $this->assertStringNotContainsString('<audio', $html);
        $response->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        foreach (['css/style.css', 'css/v4.css', 'css/bikini.css', 'js/app.js', 'js/asset-display.js'] as $file) {
            $this->assertFileExists(public_path("static/{$file}"));
        }
    }

    public function test_save_once_on_repeated_submission(): void
    {
        $data = $this->payload(['message' => 'À bientôt']);
        foreach ([1, 2] as $attempt) {
            $this->post('/rsvp', $data)->assertStatus(303)->assertRedirect('/merci');
        }
        $this->assertSame(1, $this->replyCount());
        $entry = Rsvp::sole();
        $this->assertSame([2, 1, true], [$entry->adults, $entry->children, $entry->gluten]);
        $guests = Guest::orderBy('position')->get()->map(fn ($g) => [$g->name, $g->is_child, $g->gluten])->all();
        $this->assertSame([['Élodie', false, false], ['Paul', false, true], ['Lou', true, false]], $guests);
        $page = $this->get('/merci')->getContent();
        $this->assertStringContainsString('Ta réponse est enregistrée', $page);
        $this->assertStringContainsString('/reponse/', $page);
    }

    public static function invalidChanges(): array
    {
        return [
            'prénom vide' => [['first_name' => '   ']],
            'nom trop long' => [['last_name' => str_repeat('x', 101)]],
            'présence inconnue' => [['attending' => 'maybe']],
            'prénom invité trop long' => [['guest-1-name' => str_repeat('x', 61)]],
            'précision trop longue' => [['guest-1-note' => str_repeat('x', 301)]],
            'message trop long' => [['message' => str_repeat('x', 2001)]],
            'personne sans prénom' => [['guest-2-name' => '', 'guest-2-gluten' => 'on']],
        ];
    }

    #[DataProvider('invalidChanges')]
    public function test_validation_preserves_form(array $changes): void
    {
        $response = $this->post('/rsvp', $this->payload($changes));
        $response->assertStatus(422);
        $this->assertStringContainsString('id="form-errors"', $response->getContent());
        $this->assertStringContainsString('name="submission_token"', $response->getContent());
        $this->assertSame(0, $this->replyCount());
    }

    public function test_blank_extra_rows_are_ignored(): void
    {
        $this->post('/rsvp', $this->payload(['guest-3-name' => '', 'guest-3-kind' => 'adult']))->assertStatus(303);
        $this->assertSame(3, Guest::count());
    }

    public function test_absent_clears_guests_and_diet(): void
    {
        $this->post('/rsvp', $this->payload(['guest-1-note' => 'Noix', 'attending' => 'no']))->assertStatus(303);
        $entry = Rsvp::sole();
        $this->assertFalse($entry->attending);
        $this->assertSame([0, 0], [$entry->adults, $entry->children]);
        $this->assertFalse($entry->gluten);
        $this->assertNull($entry->other_allergies);
        $this->assertSame(0, Guest::count());
    }

    public function test_csrf_required(): void
    {
        $this->post('/rsvp', $this->payload(['_token' => 'forged']))->assertStatus(403);
        $this->assertSame(0, $this->replyCount());
        $this->post('/admin/login', ['username' => 'admin', 'password' => config('bikini.admin_password')])->assertStatus(403);
    }

    public function test_tampered_submission(): void
    {
        $data = $this->payload();
        $data['submission_token'] .= 'broken';
        $response = $this->post('/rsvp', $data);
        $response->assertStatus(400);
        $this->assertSame(0, $this->replyCount());
        $this->assertNotSame($data['submission_token'], $this->field($response->getContent(), 'submission_token'));
    }

    public function test_database_failure_can_retry(): void
    {
        $data = $this->payload();
        $fail = true;
        Rsvp::creating(function () use (&$fail) {
            if ($fail) {
                $fail = false;
                throw new RuntimeException('base indisponible');
            }
        });
        $response = $this->post('/rsvp', $data);
        $response->assertStatus(503);
        $this->assertStringContainsString('Élodie', $response->getContent());
        $this->post('/rsvp', $data)->assertStatus(303);
        $this->assertSame(1, $this->replyCount());
    }

    public function test_no_false_success_page(): void
    {
        $this->get('/merci')->assertRedirect('/rsvp');
    }

    public function test_telegram_notification(): void
    {
        config(['bikini.telegram_bot_token' => '123:secret', 'bikini.telegram_chat_id' => '-10042']);
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true])]);
        $this->post('/rsvp', $this->payload(['guest-1-note' => 'Privé']))->assertStatus(303);
        Http::assertSent(function ($request) {
            $text = $request['text'];

            return $request->url() === 'https://api.telegram.org/bot123:secret/sendMessage'
                && $request['chat_id'] === '-10042'
                && str_contains($text, 'Élodie Éponge') && str_contains($text, '2 adultes, 1 enfant')
                && str_contains($text, 'Total : 3 personnes attendues')
                && ! str_contains($text, 'Privé') && ! str_contains(strtolower($text), 'gluten');
        });
    }

    public function test_notification_failure_does_not_lose_reply(): void
    {
        config(['bikini.telegram_bot_token' => '123:secret', 'bikini.telegram_chat_id' => '42']);
        Http::fake(fn () => throw new ConnectionException('bot123:secret'));
        Log::spy();
        $this->post('/rsvp', $this->payload())->assertStatus(303);
        $this->assertSame(1, $this->replyCount());
        Log::shouldHaveReceived('warning')->withArgs(fn ($message) => ! str_contains($message, 'secret'));
    }

    public function test_edit_reply_with_personal_link(): void
    {
        $this->post('/rsvp', $this->payload());
        $token = $this->editToken();
        $page = $this->get("/reponse/{$token}");
        $page->assertOk()->assertCookie('bikini_reply', $token);
        $this->assertStringContainsString('value="Paul"', $page->getContent());
        $this->post("/reponse/{$token}", [
            '_token' => $this->field($page->getContent(), '_token'), 'first_name' => 'Élodie', 'last_name' => 'Éponge',
            'attending' => 'yes', 'guest-0-name' => 'Élodie', 'guest-0-kind' => 'adult', 'guest-0-vegan' => 'on',
        ])->assertStatus(303)->assertRedirect('/merci');
        $this->assertStringContainsString('Réponse mise à jour', $this->get('/merci')->getContent());
        $entry = Rsvp::sole();
        $this->assertSame([1, 0, true, false], [$entry->adults, $entry->children, $entry->vegan, $entry->gluten]);
        $this->assertSame(['Élodie'], Guest::pluck('name')->all());
        $this->assertNotNull(ReplyMeta::sole()->updated_at);
        $this->get('/reponse/inconnu')->assertNotFound();
    }

    public function test_remembered_reply_on_home(): void
    {
        $this->assertStringNotContainsString('Modifier ma réponse', $this->get('/')->getContent());
        $this->post('/rsvp', $this->payload())->assertCookie('bikini_reply');
        $token = $this->editToken();
        $home = $this->withCookie('bikini_reply', $token)->get('/')->getContent();
        $this->assertStringContainsString("/reponse/{$token}", $home);
        preg_match('/<div class="quick-rsvp">(.*?)<\/div>/s', $home, $strip);
        $this->assertStringContainsString("href=\"/reponse/{$token}\"", $strip[1]);
        $this->assertStringNotContainsString('href="/rsvp"', $strip[1]);
    }

    public function test_home_has_quick_reply_for_phones(): void
    {
        preg_match('/<div class="quick-rsvp">(.*?)<\/div>/s', $this->get('/')->getContent(), $strip);
        $this->assertStringContainsString('3 juillet 2027 à 18:00', $strip[1]);
        $this->assertStringContainsString('href="/rsvp"', $strip[1]);
    }

    public function test_add_and_remove_person_without_javascript(): void
    {
        $html = $this->post('/rsvp', $this->payload(['action' => 'add']))->getContent();
        $this->assertStringContainsString('name="guest-3-name"', $html);
        $this->assertSame(0, $this->replyCount());
        $html = $this->post('/rsvp', $this->payload(['action' => 'remove-1']))->getContent();
        $this->assertStringNotContainsString('value="Paul"', $html);
        $this->assertStringContainsString('value="Lou"', $html);
    }

    public function test_registrations_closed_page_shows_reply(): void
    {
        $data = $this->payload();
        $this->post('/rsvp', $data);
        $token = $this->editToken();
        $retry = $this->payload();
        Setting::create(['key' => 'registrations_closed', 'value' => '1']);
        $this->assertStringContainsString('Les inscriptions sont fermées', $this->get('/rsvp')->getContent());
        $closed = $this->get("/reponse/{$token}")->getContent();
        $this->assertStringContainsString('Les inscriptions sont fermées', $closed);
        $this->assertStringContainsString('Paul · Sans gluten', $closed);
        $this->post('/rsvp', $retry)->assertStatus(403);  // page « fermé », rien d'enregistré
        $this->assertSame(1, $this->replyCount());
    }

    public function test_calendar_and_robots(): void
    {
        $response = $this->get('/evenement.ics');
        $this->assertStringStartsWith('text/calendar', $response->headers->get('Content-Type'));
        $body = $response->getContent();
        $this->assertStringContainsString('DTSTART:20270703T160000Z', $body);
        $this->assertStringContainsString('LOCATION:Rue de la Mer 1\\, Bruxelles', $body);
        foreach (explode("\r\n", $body) as $line) {
            $this->assertLessThanOrEqual(75, strlen($line));
        }
        $robots = $this->get('/robots.txt')->getContent();
        $groups = array_map(fn ($block) => explode("\n", $block), explode("\n\n", trim($robots)));
        $this->assertContains('User-agent: facebookexternalhit', $groups[0]);
        $this->assertContains('User-agent: Facebot', $groups[0]);
        $this->assertContains('Allow: /', $groups[0]);
        $this->assertNotContains('Disallow: /', $groups[0]);
        $this->assertSame(['User-agent: *', 'Disallow: /'], end($groups));
    }

    public function test_home_shows_hosts_photo_and_signs(): void
    {
        $home = $this->get('/')->getContent();
        $this->assertStringContainsString('/static/photos/hotes.webp?v=', $home);
        $this->assertStringContainsString('Tu es invité·e', $home);
        $this->assertStringContainsString('BIKINI BOTTOM</strong>', $home);
        $this->assertLessThan(strpos($home, '/static/js/app.js'), strpos($home, '/static/js/asset-display.js'));
        // Ordre de la scène : Bob, panneau, Patrick, Gary.
        $this->assertLessThan(strpos($home, 'class="stage-sign"'), strpos($home, 'id="bob-easteregg"'));
        $this->assertLessThan(strpos($home, 'id="patrick-easteregg"'), strpos($home, 'class="stage-sign"'));
        preg_match('/<link rel="icon" href="([^"?]+)/', $home, $icon);
        $this->assertFileExists(public_path(ltrim($icon[1], '/')));
    }

    public function test_home_and_form_talk_about_platters(): void
    {
        $this->assertStringContainsString('Des platines de pizza', $this->get('/')->getContent());
        $this->assertStringContainsString('sur sa part de platine', $this->get('/rsvp')->getContent());
    }

    public function test_fred_hides_in_the_sand_on_home(): void
    {
        $home = $this->get('/')->getContent();
        $this->assertStringContainsString('id="fred-easteregg"', $home);
        $this->assertStringContainsString('Fred, un poisson qui passait par là', $home);
    }

    public function test_missing_required_fields_popup(): void
    {
        $form = $this->get('/rsvp')->getContent();
        $this->assertStringContainsString('id="missing-dialog"', $form);
        $this->assertStringContainsString('Holà, moussaillon', $form);
        $this->assertStringContainsString('data-missing="Le prénom"', $form);
        $this->assertStringContainsString('id="attending-field"', $form);
    }

    public function test_template_escapes_guest_input(): void
    {
        $this->post('/rsvp', $this->payload(['message' => '<script>alert("x")</script>']));
        $this->login();
        $html = $this->get('/admin')->getContent();
        $this->assertStringNotContainsString('<script>alert("x")</script>', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
    }
}
