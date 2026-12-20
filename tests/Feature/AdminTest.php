<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Guest;
use App\Models\ReplyMeta;
use App\Models\Rsvp;
use App\Support\Replies;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Bureau de M. Krabs : connexion, équipe, exports, platines, infos pratiques. */
class AdminTest extends TestCase
{
    private function csvRows(string $content): array
    {
        $this->assertStringStartsWith("\xEF\xBB\xBF", $content);
        $lines = preg_split('/\r?\n/', trim(substr($content, 3)));

        return array_map(fn ($line) => str_getcsv($line, ';', '"', ''), $lines);
    }

    public function test_admin_auth_filters_csv_and_logout(): void
    {
        $this->get('/admin')->assertRedirect('/admin/login');
        $this->get('/admin/export.csv')->assertRedirect('/admin/login');
        $this->get('/admin/export-personnes.csv')->assertRedirect('/admin/login');
        $this->post('/rsvp', $this->payload(['message' => '=HYPERLINK(123)']));
        $this->login()->assertRedirect('/admin');
        $html = $this->get('/admin?status=restrictions&q=Paul')->getContent();
        foreach (['Élodie', 'Commande des platines', 'Sans gluten'] as $text) {
            $this->assertStringContainsString($text, $html);
        }
        $this->assertStringContainsString('Aucune réponse trouvée', $this->get('/admin?q=introuvable')->getContent());
        $households = $this->csvRows($this->get('/admin/export.csv')->assertOk()->streamedContent());
        $this->assertStringStartsWith("'=HYPERLINK", $households[1][11]);
        $people = $this->csvRows($this->get('/admin/export-personnes.csv')->streamedContent());
        $this->assertSame(['Élodie', 'Paul', 'Lou'], array_column(array_slice($people, 1), 1));
        $this->assertSame('Oui', $people[2][3]);
        $this->post('/admin/logout')->assertStatus(403);
        $this->post('/admin/logout', ['_token' => $this->adminCsrf()])->assertRedirect('/admin/login');
        $this->get('/admin')->assertRedirect('/admin/login');
    }

    public function test_legacy_reply_shown_in_admin(): void
    {
        Rsvp::create(['first_name' => 'Ancien', 'last_name' => 'Format', 'attending' => true, 'adults' => 2,
            'children' => 1, 'gluten' => true, 'created_at' => '2026-01-01 12:00:00']);
        $this->login();
        $html = $this->get('/admin')->getContent();
        $this->assertStringContainsString('Ancien Format (foyer)', $html);
        $this->assertStringContainsString('réponse sans détail par personne', $html);
        $this->assertSame(1, ReplyMeta::count());  // lien de modification créé pour l'ancienne réponse
        $this->assertStringContainsString('value="Ancien"', $this->get('/reponse/'.$this->editToken())->getContent());
    }

    public function test_unicode_login_and_rate_limit(): void
    {
        foreach (range(1, 5) as $attempt) {
            $this->loginAs('é', 'é')->assertStatus(401);
        }
        $this->login()->assertStatus(429)->assertHeader('Retry-After', '900');
    }

    public function test_registrations_can_be_closed_by_admin(): void
    {
        $this->login();
        $csrf = $this->adminCsrf();
        $this->post('/admin/inscriptions', ['_token' => $csrf, 'closed' => '1'])->assertRedirect('/admin');
        $this->assertStringContainsString('Les inscriptions sont fermées', $this->get('/rsvp')->getContent());
        $this->assertStringContainsString('🔓 Rouvrir', $this->get('/admin')->getContent());
        $this->post('/admin/inscriptions', ['_token' => $csrf, 'closed' => '0']);
        $this->assertStringContainsString('name="submission_token"', $this->get('/rsvp')->getContent());
    }

    public function test_admin_delete_and_platter_summary(): void
    {
        $this->post('/rsvp', $this->payload());
        $this->login();
        $html = $this->get('/admin')->getContent();
        // Élodie + Lou sans restriction (1,5 part), Paul sans gluten (1 part) : 2,5 parts -> 1 platine de 6.
        [$groups, , $platters] = Replies::platterSummary(Replies::load());
        $this->assertSame(1, $platters);
        $shares = array_combine(array_column($groups, 'label'), array_map(fn ($g) => round($g['share'], 2), $groups));
        $this->assertSame(['Sans restriction' => 0.25, 'Sans gluten' => 0.17], $shares);
        $this->assertStringContainsString('À commander : <strong>1 platine</strong>', $html);
        $this->assertStringContainsString('≈ 0,3', $html);
        $this->assertStringContainsString('≈ 0,2', $html);
        $this->post('/admin/reponses/'.Rsvp::sole()->id.'/supprimer', ['_token' => $this->field($html, '_token')]);
        $this->assertSame(0, $this->replyCount());
        $this->assertSame(0, Guest::count());
    }

    public function test_platter_count_rounds_up_on_the_total(): void
    {
        $reply = fn ($adults, $children = 0) => ['rsvp' => new Rsvp(['first_name' => 'F', 'last_name' => 'F',
            'attending' => true, 'adults' => $adults, 'children' => $children, 'gluten' => false, 'lactose' => false,
            'nuts' => false, 'vegetarian' => false, 'vegan' => false]), 'guests' => collect(), 'meta' => null];
        $this->assertSame(0, Replies::platterSummary([])[2]);
        $this->assertSame(1, Replies::platterSummary([$reply(6)])[2]);     // pile 6 personnes
        $this->assertSame(2, Replies::platterSummary([$reply(6, 1)])[2]);  // 6,5 parts
        $this->assertSame(1, Replies::platterSummary([$reply(4, 4)])[2]);  // 4 + 4 enfants = 6 parts
        $this->assertSame('0,3', Replies::decimalFr(0.25));
    }

    public function test_telegram_test_button(): void
    {
        $this->post('/admin/telegram-test')->assertRedirect('/admin/login');
        $this->login();
        $csrf = $this->adminCsrf();
        $this->post('/admin/telegram-test', ['_token' => $csrf]);
        $html = $this->get('/admin')->getContent();
        $this->assertStringContainsString('non configurées', $html);
        $this->assertStringContainsString('pas configuré', $html);

        config(['bikini.telegram_bot_token' => '123:secret', 'bikini.telegram_chat_id' => '-10042']);
        Http::fake(['api.telegram.org/*' => Http::sequence()
            ->push(['ok' => true])
            ->push(['ok' => false, 'description' => 'Bad Request: chat not found'], 400)]);
        $this->post('/admin/telegram-test', ['_token' => $csrf]);
        $this->assertStringContainsString('Message de test envoyé', $this->get('/admin')->getContent());
        Http::assertSent(fn ($request) => str_contains($request['text'], 'Message de test'));
        $this->assertStringNotContainsString('Message de test envoyé', $this->get('/admin')->getContent());  // une seule fois

        $this->post('/admin/telegram-test', ['_token' => $csrf]);
        $html = $this->get('/admin')->getContent();
        $this->assertStringContainsString('chat not found', $html);
        $this->assertStringContainsString('signe moins', $html);
        $this->assertStringNotContainsString('secret', $html);
    }

    public function test_admin_edits_practical_infos(): void
    {
        $home = $this->get('/')->getContent();
        $this->assertStringContainsString('Le guide du voyageur', $home);
        $this->assertStringContainsString('Tenue vestimentaire', $home);
        $this->assertStringNotContainsString('Comment venir', $home);
        $this->login();
        $data = ['_token' => $this->adminCsrf(), 'access' => "Parking rue des Coraux\n- Bus 71", 'dress' => '', 'program' => '18h : apéro'];
        $this->post('/admin/infos', $data)->assertRedirect('/admin#infos');
        $home = $this->get('/')->getContent();
        $this->assertStringContainsString('Comment venir', $home);
        $this->assertStringContainsString('<li>Bus 71</li>', $home);
        $this->assertStringContainsString('18h : apéro', $home);
        $this->assertStringNotContainsString('Tenue vestimentaire', $home);  // bloc vidé : masqué
        $this->assertStringContainsString('Parking rue des Coraux', str_replace("\r\n ", '', $this->get('/evenement.ics')->getContent()));
        $this->post('/admin/infos', ['_token' => 'forged', 'access' => 'Pirate'] + $data);
        $this->assertStringNotContainsString('Pirate', $this->get('/')->getContent());
    }

    public function test_admin_shows_site_version_matching_changelog(): void
    {
        preg_match('/^## Version (\S+)/m', file_get_contents(base_path('CHANGELOG.md')), $latest);
        $this->assertSame(config('app.version'), $latest[1]);
        $needle = "Version du site : <strong>{$latest[1]}</strong>";
        $this->assertStringNotContainsString($needle, $this->get('/')->getContent());
        $this->login();
        $this->assertStringContainsString($needle, $this->get('/admin')->getContent());
    }

    public function test_owner_manages_co_organisers(): void
    {
        $this->login();
        $csrf = $this->adminCsrf();
        $this->post('/admin/equipe', ['_token' => $csrf, 'username' => 'mollye', 'password' => 'trop-court']);
        $this->assertStringContainsString('au moins 12 caractères', $this->get('/admin')->getContent());
        $this->post('/admin/equipe', ['_token' => $csrf, 'username' => 'admin', 'password' => str_repeat('x', 20)]);
        $this->assertStringContainsString('administrateur principal', $this->get('/admin')->getContent());
        $this->post('/admin/equipe', ['_token' => $csrf, 'username' => '  Mollye ', 'password' => 'Mot-de-passe-mollye-1']);
        $this->assertStringContainsString('« mollye » peut maintenant se connecter', $this->get('/admin')->getContent());
        $account = Admin::sole();
        $this->assertSame('mollye', $account->username);
        $this->assertStringNotContainsString('Mot-de-passe', $account->password_hash);

        // Mollye se connecte (nouvelle session) : elle voit le bureau mais ne gère pas l'équipe.
        $this->flushSession();
        $this->loginAs('mollye', 'mauvais-mot-de-passe')->assertStatus(401);
        $this->loginAs('Mollye', 'Mot-de-passe-mollye-1')->assertRedirect('/admin');
        $dashboard = $this->get('/admin')->getContent();
        $this->assertStringContainsString('Connecté·e : <strong>mollye</strong>', $dashboard);
        $this->assertStringNotContainsString('Ajouter / changer le mot de passe', $dashboard);
        $coCsrf = $this->adminCsrf();
        $this->post('/admin/equipe', ['_token' => $coCsrf, 'username' => 'intrus', 'password' => str_repeat('x', 20)]);
        $this->post("/admin/equipe/{$account->id}/supprimer", ['_token' => $coCsrf]);
        $this->assertSame(['mollye'], Admin::pluck('username')->all());

        // Compte retiré : la session ouverte de Mollye est coupée aussitôt.
        $account->delete();
        $this->get('/admin')->assertRedirect('/admin/login');
        $this->flushSession();
        $this->loginAs('mollye', 'Mot-de-passe-mollye-1')->assertStatus(401);
    }

    public function test_owner_changes_password_and_removes_member(): void
    {
        $this->login();
        $csrf = $this->adminCsrf();
        $this->post('/admin/equipe', ['_token' => $csrf, 'username' => 'mollye', 'password' => 'Premier-mot-de-passe']);
        $this->post('/admin/equipe', ['_token' => $csrf, 'username' => 'mollye', 'password' => 'Nouveau-mot-de-passe']);
        $this->assertStringContainsString('Mot de passe de « mollye » changé', $this->get('/admin')->getContent());
        $this->post('/admin/equipe/'.Admin::sole()->id.'/supprimer', ['_token' => $csrf]);
        $this->assertStringContainsString('plus accès à l&#039;administration', $this->get('/admin')->getContent());
        $this->assertSame(0, Admin::count());
    }

    public function test_python_scrypt_accounts_are_refused_without_error(): void
    {
        Admin::create(['username' => 'ancien', 'password_hash' => 'scrypt$00ff$abcd', 'created_by' => 'admin']);
        $this->loginAs('ancien', 'Nimporte-quel-mot')->assertStatus(401);
    }

    public function test_admin_adds_reply_for_guest_even_when_closed(): void
    {
        $this->get('/admin/ajouter')->assertRedirect('/admin/login');
        config(['bikini.telegram_bot_token' => '123:secret', 'bikini.telegram_chat_id' => '42']);
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true])]);
        $this->login();
        $this->post('/admin/inscriptions', ['_token' => $this->adminCsrf(), 'closed' => '1']);
        $html = $this->get('/admin/ajouter')->getContent();
        $this->assertStringContainsString('Ajouter la réponse d&#039;un invité', $html);
        $this->assertStringContainsString('action="/admin/ajouter"', $html);
        $response = $this->post('/admin/ajouter', [
            '_token' => $this->field($html, '_token'), 'submission_token' => $this->field($html, 'submission_token'),
            'first_name' => 'Mamie', 'last_name' => 'Krabs', 'attending' => 'yes',
            'guest-0-name' => 'Mamie', 'guest-0-kind' => 'adult', 'guest-0-lactose' => 'on',
        ]);
        $response->assertRedirect('/admin')->assertCookieMissing('bikini_reply');
        $dashboard = $this->get('/admin')->getContent();
        $this->assertStringContainsString('Réponse de Mamie Krabs ajoutée', $dashboard);
        $this->assertStringContainsString('/reponse/'.$this->editToken(), $dashboard);
        $this->assertTrue(Guest::sole()->lactose);
        Http::assertSent(fn ($request) => str_starts_with($request['text'], '➕ Réponse ajoutée par admin'));
        $this->assertStringNotContainsString('Modifier ma réponse', $this->get('/')->getContent());
    }

    public function test_demo_seed_refuses_real_instance_then_fills_demo(): void
    {
        $this->artisan('bikini:demo')->assertFailed();
        $this->assertSame(0, $this->replyCount());
        config(['bikini.title' => "[DÉMO] Nos 30 ans sous l'océan"]);
        $this->artisan('bikini:demo')->expectsOutputToContain('Démo prête : 15 réponses (12 présentes)')->assertSuccessful();
        $this->assertSame(15, $this->replyCount());
        $this->artisan('bikini:demo')->assertFailed();  // déjà rempli : il faut --reset
        $this->artisan('bikini:demo --reset')->assertSuccessful();
        $this->assertSame(15, $this->replyCount());
        $this->login();
        $this->assertStringContainsString('Sandrine Corail', $this->get('/admin')->getContent());
    }
}
