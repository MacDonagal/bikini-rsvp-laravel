<?php

namespace Tests;

use App\Models\ReplyMeta;
use App\Models\Rsvp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;

abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // Aucun service extérieur pendant les tests.
        Http::preventStrayRequests();
    }

    /** Valeur d'un champ caché (jeton CSRF « _token », jeton d'envoi…) dans une page HTML. */
    protected function field(string $html, string $name): string
    {
        $this->assertMatchesRegularExpression('/name="'.preg_quote($name, '/').'" value="([^"]+)"/', $html);
        preg_match('/name="'.preg_quote($name, '/').'" value="([^"]+)"/', $html, $match);

        return html_entity_decode($match[1]);
    }

    /** Foyer de 3 personnes : Élodie (adulte), Paul (adulte, sans gluten), Lou (enfant). */
    protected function payload(array $overrides = []): array
    {
        $html = $this->get('/rsvp')->getContent();

        return array_merge([
            'first_name' => 'Élodie', 'last_name' => 'Éponge', 'attending' => 'yes',
            '_token' => $this->field($html, '_token'), 'submission_token' => $this->field($html, 'submission_token'),
            'guest-0-name' => '', 'guest-0-kind' => 'adult',
            'guest-1-name' => 'Paul', 'guest-1-kind' => 'adult', 'guest-1-gluten' => 'on',
            'guest-2-name' => 'Lou', 'guest-2-kind' => 'child',
        ], $overrides);
    }

    protected function loginAs(string $username, string $password)
    {
        $csrf = $this->field($this->get('/admin/login')->getContent(), '_token');

        return $this->post('/admin/login', ['username' => $username, 'password' => $password, '_token' => $csrf]);
    }

    protected function login()
    {
        return $this->loginAs(config('bikini.admin_username'), config('bikini.admin_password'));
    }

    protected function adminCsrf(): string
    {
        return $this->field($this->get('/admin')->getContent(), '_token');
    }

    protected function replyCount(): int
    {
        return Rsvp::count();
    }

    protected function editToken(): string
    {
        return ReplyMeta::sole()->edit_token;
    }
}
