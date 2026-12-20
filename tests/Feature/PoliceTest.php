<?php

namespace Tests\Feature;

use App\Models\Guest;
use App\Support\GuideTexts;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Police de Bikini Bottom (liste noire) et mise en forme des textes du guide. */
class PoliceTest extends TestCase
{
    public static function fabriceCases(): array
    {
        return [
            'répondant' => [['first_name' => 'Fabrice']],
            'casse et espaces' => [['first_name' => '  fabrice  ', 'last_name' => 'X']],
            'personne ajoutée' => [['guest-1-name' => 'FABRICE']],
            'prénom composé' => [['guest-2-name' => 'Jean-Fabrice']],
            'même pour dire non' => [['first_name' => 'Fabrice', 'attending' => 'no']],
        ];
    }

    #[DataProvider('fabriceCases')]
    public function test_bikini_bottom_police_refuses_fabrice(array $overrides): void
    {
        $response = $this->post('/rsvp', $this->payload($overrides))->assertStatus(422);
        $this->assertSame(0, $this->replyCount());
        $html = $response->getContent();
        $this->assertStringContainsString('Police de Bikini Bottom', $html);
        $this->assertStringContainsString('liste noire', $html);
        $this->assertStringContainsString('id="police-alert" role="alert" tabindex="-1" >', $html);  // bandeau visible
        $this->assertStringNotContainsString('Encore un petit détail', $html);
    }

    public static function oceaneCases(): array
    {
        return [
            [['first_name' => 'Océane']],
            [['guest-1-name' => 'OCEANE']],
            [['guest-2-name' => 'Marie-Océane']],
        ];
    }

    #[DataProvider('oceaneCases')]
    public function test_bikini_bottom_police_refuses_oceane(array $overrides): void
    {
        $html = $this->post('/rsvp', $this->payload($overrides))->assertStatus(422)->getContent();
        $this->assertSame(0, $this->replyCount());
        $this->assertStringContainsString("Le nom «\u{a0}Océane\u{a0}» figure sur la liste noire", $html);
        $policeText = explode('</p>', explode('id="police-text"', $html)[1])[0];
        $this->assertStringNotContainsString('Fabrice', $policeText);
    }

    public function test_police_lets_similar_names_through(): void
    {
        $form = $this->get('/rsvp')->getContent();
        $this->assertStringContainsString('data-banned="fabrice oceane"', $form);
        $this->assertStringContainsString('id="police-alert" role="alert" tabindex="-1" hidden', $form);
        $this->post('/rsvp', $this->payload(['guest-1-name' => 'Fabricette', 'guest-2-name' => 'Fabien']))
            ->assertStatus(303);
        $this->assertSame(1, $this->replyCount());
    }

    public function test_police_message_names_the_refused_person_in_browser_too(): void
    {
        $form = $this->get('/rsvp')->getContent();
        $this->assertStringContainsString('data-template="Halte-là', $form);
        $this->assertStringContainsString('{name}', $form);
        preg_match('/data-banned-labels="([^"]+)"/', $form, $labels);
        $this->assertSame(['fabrice' => 'Fabrice', 'oceane' => 'Océane'],
            json_decode(html_entity_decode($labels[1]), true));
    }

    public function test_police_also_guards_edits_and_admin_additions(): void
    {
        $this->post('/rsvp', $this->payload());
        $token = $this->editToken();
        $html = $this->get("/reponse/{$token}")->getContent();
        $edited = $this->post("/reponse/{$token}", [
            '_token' => $this->field($html, '_token'), 'first_name' => 'Élodie', 'last_name' => 'Éponge',
            'attending' => 'yes', 'guest-0-name' => 'Élodie', 'guest-0-kind' => 'adult',
            'guest-1-name' => 'Fabrice', 'guest-1-kind' => 'adult',
        ]);
        $edited->assertStatus(422);
        $this->assertStringContainsString('liste noire', $edited->getContent());
        $this->assertNotContains('Fabrice', Guest::pluck('name')->all());

        $this->login();
        $html = $this->get('/admin/ajouter')->getContent();
        $added = $this->post('/admin/ajouter', [
            '_token' => $this->field($html, '_token'), 'submission_token' => $this->field($html, 'submission_token'),
            'first_name' => 'Fabrice', 'last_name' => 'Plancton', 'attending' => 'yes', 'guest-0-kind' => 'adult',
        ]);
        $added->assertStatus(422);
        $this->assertStringContainsString('liste noire', $added->getContent());
        $this->assertSame(1, $this->replyCount());
    }

    public function test_rich_text_is_safe_and_formatted(): void
    {
        $html = (string) GuideTexts::richText("Intro <b>gras</b>\nligne 2\n\n- un\n- deux https://exemple.be/plan.\n\n<script>x</script>");
        $this->assertStringContainsString('<p>Intro &lt;b&gt;gras&lt;/b&gt;<br>ligne 2</p>', $html);
        $this->assertStringContainsString('<ul><li>un</li><li>deux <a href="https://exemple.be/plan"', $html);
        $this->assertStringContainsString('</a>.</li></ul>', $html);
        $this->assertStringNotContainsString('<script>', $html);
    }
}
