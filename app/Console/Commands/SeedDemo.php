<?php

namespace App\Console\Commands;

use App\Models\Guest;
use App\Models\Receipt;
use App\Models\ReplyMeta;
use App\Models\Rsvp;
use App\Support\GuideTexts;
use App\Support\Replies;
use App\Support\ReplyStore;
use App\Support\RsvpForm;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Remplit une instance de DÉMO avec de faux invités (port de tools/seed_demo.py).
 * Garde-fou : refuse si EVENT_TITLE ne contient pas « DÉMO » (ou « DEMO »).
 */
class SeedDemo extends Command
{
    protected $signature = 'bikini:demo {--reset : Efface d\'abord TOUTES les réponses}';

    protected $description = 'Remplit une instance de démo avec de faux invités';

    /** [prénom, nom, présent, message, [[prénom, enfant, régimes, précision]]] */
    private const HOUSEHOLDS = [
        ['Sandrine', 'Corail', true, 'Trop hâte ! On viendra déguisés en famille de méduses 🪼', [
            ['Sandrine', false, ['vegetarian'], ''], ['Marc', false, [], ''],
            ['Lou', true, [], ''], ['Nino', true, ['nuts'], 'Allergie sévère aux noix de cajou']]],
        ['Kevin', 'Lagon', true, 'Je ramène ma bouée canard 🦆', [['Kevin', false, [], '']]],
        ['Amandine', 'Récif', true, '', [['Amandine', false, ['gluten'], 'Coeliaque'], ['Julien', false, [], '']]],
        ['Mehdi', 'Écume', true, 'Joyeux anniversaire en avance ! 🎂', [
            ['Mehdi', false, ['no_pork'], ''], ['Sarah', false, ['no_pork'], ''], ['Adam', true, ['no_pork'], '']]],
        ['Chloé', 'Marée', true, '', [['Chloé', false, ['vegan'], ''], ['Thomas', false, ['vegetarian'], '']]],
        ['Bernard', 'Ancre', false, 'Désolé, on sera en vacances… à la mer justement ! Bonne fête 🌊', []],
        ['Laura', 'Perle', true, 'On a déjà commandé nos chemises hawaïennes 🌺', [
            ['Laura', false, [], ''], ['Antoine', false, ['lactose'], ''],
            ['Emma', true, [], ''], ['Léo', true, [], ''], ['Jade', true, ['lactose'], '']]],
        ['Pierre', 'Bigorneau', true, '', [['Pierre', false, [], ''], ['Nadia', false, [], '']]],
        ['Fatima', 'Algue', true, 'Vous êtes les meilleurs !', [['Fatima', false, ['vegetarian', 'no_pork'], '']]],
        ['Hugo', 'Phare', false, "Mariage d'un cousin ce jour-là, je vous embrasse !", []],
        ['Manon', 'Coquillage', true, '', [
            ['Manon', false, ['gluten', 'lactose'], ''], ['Yanis', false, [], ''], ['Rose', true, [], '']]],
        ['David', 'Hublot', true, 'Je m\'occupe du karaoké si besoin 🎤', [['David', false, [], '']]],
        ['Élise', 'Mouette', true, '', [['Élise', false, ['nuts'], 'Pas de pesto non plus'], ['Samuel', false, [], '']]],
        ['Grégory', 'Crevette', true, '', [
            ['Grégory', false, [], ''], ['Inès', false, ['vegetarian'], ''], ['Malo', true, [], '']]],
        ['Sophie', 'Dauphin', false, '', []],
    ];

    public function handle(): int
    {
        $title = mb_strtoupper((string) config('bikini.title'));
        if (! str_contains($title, 'DÉMO') && ! str_contains($title, 'DEMO')) {
            $this->error("Refusé : EVENT_TITLE doit contenir « DÉMO » (ex. « [DÉMO] Nos 30 ans sous l'océan »).");
            $this->line('Ce garde-fou évite de remplir la vraie instance avec de faux invités.');

            return self::FAILURE;
        }
        $existing = Rsvp::count();
        if ($existing && ! $this->option('reset')) {
            $this->error("La base contient déjà {$existing} réponse(s). Relance avec --reset pour tout effacer.");

            return self::FAILURE;
        }

        DB::transaction(function () {
            if ($this->option('reset')) {
                foreach ([Guest::class, ReplyMeta::class, Receipt::class, Rsvp::class] as $model) {
                    $model::query()->delete();
                }
            }
            $start = now('UTC')->subDays(count(self::HOUSEHOLDS));
            foreach (self::HOUSEHOLDS as $i => [$first, $last, $attending, $message, $people]) {
                $state = ['first_name' => $first, 'last_name' => $last, 'attending' => $attending ? 'yes' : 'no',
                    'message' => $message, 'guests' => array_map(fn ($p) => [
                        'name' => $p[0], 'child' => $p[1], 'diets' => $p[2], 'note' => $p[3]], $people)];
                [$values, $guests] = RsvpForm::householdValues($state);
                $created = $start->copy()->addDays($i)->addHours($i % 7)->addMinutes(13 * $i % 60);
                $rsvp = Rsvp::create($values + ['created_at' => $created->format('Y-m-d H:i:s.u')]);
                foreach (ReplyStore::guestRows($rsvp->id, $guests) as $row) {
                    Guest::create($row);
                }
                ReplyMeta::create(['rsvp_id' => $rsvp->id, 'edit_token' => Replies::newToken()]);
            }
        });

        GuideTexts::save([
            'access' => "Salle de démonstration, rue du Récif 30, 1000 Bruxelles.\n\n"
                ."- Parking gratuit devant la salle\n- Arrêt de bus « Plage » à 200 m\n\n"
                ."Ceci est une instance de démo : l'adresse est fictive.",
            'dress' => GuideTexts::DEFAULT_DRESS,
            'program' => "- 16h00 : accueil et verre de bienvenue au bar\n- 17h00 : jeux et quiz Bikini Bottom\n"
                ."- 19h00 : platines de pizza\n- 21h00 : gâteau et discours\n- 21h30 : blind test, karaoké et piste de danse",
        ]);

        $present = array_filter(self::HOUSEHOLDS, fn ($h) => $h[2]);
        $people = array_merge(...array_map(fn ($h) => $h[4], array_values($present)));
        $children = count(array_filter($people, fn ($p) => $p[1]));
        $this->info(sprintf('Démo prête : %d réponses (%d présentes), %d adultes et %d enfants, infos pratiques remplies.',
            count(self::HOUSEHOLDS), count($present), count($people) - $children, $children));

        return self::SUCCESS;
    }
}
