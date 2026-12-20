<?php

namespace App\Http\Controllers;

use App\Models\Admin;
use App\Models\Guest;
use App\Models\ReplyMeta;
use App\Models\Rsvp;
use App\Models\Setting;
use App\Support\AdminAuth;
use App\Support\Event;
use App\Support\GuideTexts;
use App\Support\Replies;
use App\Support\ReplyStore;
use App\Support\RsvpForm;
use App\Support\Telegram;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AdminController extends Controller
{
    /** Message après une action ; $where l'affiche dans la rubrique concernée (réglages en bas de page). */
    public static function flash(Request $request, bool $ok, string $text, ?string $where = null): void
    {
        $request->session()->put('admin_flash', ['ok' => $ok, 'text' => $text, 'where' => $where]);
    }

    private function toLogin()
    {
        return redirect('/admin/login', 303);
    }

    public function loginForm(Request $request)
    {
        if (AdminAuth::isAdmin($request)) {
            return redirect('/admin', 303);
        }

        return view('admin_login', ['error' => null]);
    }

    public function login(Request $request)
    {
        if (! $this->validCsrf($request)) {
            return response()->view('admin_login', ['error' => 'Session expirée. Réessaie.'], 403);
        }
        // Adresse du client vue par le serveur (derrière un proxy, configurer TrustProxies).
        $key = 'admin-login:'.hash_hmac('sha256', (string) $request->ip(), (string) config('app.key'));
        if (RateLimiter::tooManyAttempts($key, 5)) {
            return response()->view('admin_login', ['error' => 'Trop de tentatives. Réessaie dans 15 minutes.'], 429)
                ->header('Retry-After', '900');
        }
        RateLimiter::hit($key, 900);
        $name = AdminAuth::attempt((string) $request->input('username', ''), (string) $request->input('password', ''));
        if ($name === null) {
            return response()->view('admin_login', ['error' => 'Identifiants incorrects.'], 401);
        }
        RateLimiter::clear($key);
        $request->session()->invalidate();
        $request->session()->put(['admin' => true, 'admin_user' => $name]);

        return redirect('/admin', 303);
    }

    public function logout(Request $request)
    {
        if (! $this->validCsrf($request)) {
            return response()->view('admin_login', ['error' => 'Session expirée. Recharge la page.'], 403);
        }
        $request->session()->invalidate();

        return $this->toLogin();
    }

    public function dashboard(Request $request)
    {
        if (! AdminAuth::isAdmin($request)) {
            return $this->toLogin();
        }
        $q = is_string($request->query('q')) ? $request->query('q') : '';
        $status = is_string($request->query('status')) ? $request->query('status') : 'all';
        $replies = Replies::load();

        $matches = function (array $reply) use ($q, $status) {
            $r = $reply['rsvp'];
            $text = mb_strtolower($q);
            if ($text !== '') {
                $haystacks = ["{$r->first_name} {$r->last_name}", $r->message ?? '', $r->other_allergies ?? '',
                    ...$reply['guests']->pluck('name')->all()];
                if (! array_filter($haystacks, fn ($value) => str_contains(mb_strtolower($value), $text))) {
                    return false;
                }
            }
            $hasDiet = (bool) array_filter(Replies::people($reply), fn ($p) => $p['diets'] || $p['note']);

            return match ($status) {
                'present' => $r->attending, 'absent' => ! $r->attending,
                'restrictions' => $r->attending && $hasDiet, default => true,
            };
        };

        $present = array_values(array_filter($replies, fn ($reply) => $reply['rsvp']->attending));
        $everyone = array_merge([], ...array_map([Replies::class, 'people'], $present));
        [$groups, $notes, $platters] = Replies::platterSummary($replies);
        $children = count(array_filter($everyone, fn ($p) => $p['child']));
        $stats = [
            'responses' => count($replies), 'present' => count($present), 'absent' => count($replies) - count($present),
            'guests' => count($everyone), 'adults' => count($everyone) - $children, 'children' => $children,
            'restrictions' => count(array_filter($everyone, fn ($p) => $p['diets'] || $p['note'])),
            'platters' => $platters,
        ];
        $manuallyClosed = Setting::find('registrations_closed')?->value === '1';

        return view('admin', [
            'rows' => array_values(array_filter($replies, $matches)), 'q' => $q, 'status' => $status,
            'stats' => $stats, 'groups' => $groups, 'notes' => $notes, 'diet_labels' => RsvpForm::dietLabels(),
            'platter_people' => Replies::plainNumber(config('bikini.platter_people')),
            'manually_closed' => $manuallyClosed, 'closed' => $this->registrationsClosed(),
            'deadline_passed' => Event::deadlinePassed(), 'telegram_configured' => Telegram::configured(),
            'flash' => $request->session()->pull('admin_flash'),
            'guide_fields' => GuideTexts::fields(), 'guide_texts' => GuideTexts::load(), 'text_limit' => GuideTexts::TEXT_LIMIT,
            'admin_user' => AdminAuth::current($request), 'is_owner' => AdminAuth::isOwner($request),
            'owner_name' => AdminAuth::ownerName(), 'team' => Admin::orderBy('created_at')->orderBy('id')->get(),
            'admin_password_min' => AdminAuth::PASSWORD_MIN, 'admin_name_max' => AdminAuth::NAME_MAX,
        ]);
    }

    public function toggleRegistrations(Request $request)
    {
        if (! AdminAuth::isAdmin($request)) {
            return $this->toLogin();
        }
        if ($this->validCsrf($request)) {
            Setting::updateOrCreate(['key' => 'registrations_closed'], ['value' => $request->input('closed') === '1' ? '1' : '0']);
        }

        return redirect('/admin', 303);
    }

    public function saveInfos(Request $request)
    {
        if (! AdminAuth::isAdmin($request)) {
            return $this->toLogin();
        }
        if ($this->validCsrf($request)) {
            GuideTexts::save($request->post());
            self::flash($request, true, "Infos pratiques enregistrées : elles sont visibles sur l'accueil.", 'infos');
        }

        return redirect('/admin#infos', 303);
    }

    public function telegramTest(Request $request)
    {
        if (! AdminAuth::isAdmin($request)) {
            return $this->toLogin();
        }
        if ($this->validCsrf($request)) {
            $lines = ['🧪 Message de test', 'Les notifications Bikini RSVP fonctionnent ! 🍍'];
            if ($total = Telegram::expectedTotalLine()) {
                $lines[] = $total;
            }
            [$sent, $detail] = Telegram::send(implode("\n", $lines));
            self::flash($request, $sent, $detail, 'telegram');
        }

        return redirect('/admin#reglages', 303);
    }

    public function deleteReply(Request $request, int $id)
    {
        if (! AdminAuth::isAdmin($request)) {
            return $this->toLogin();
        }
        if ($this->validCsrf($request)) {
            DB::transaction(function () use ($id) {
                Guest::where('rsvp_id', $id)->delete();
                ReplyMeta::where('rsvp_id', $id)->delete();
                Rsvp::where('id', $id)->delete();
            });
        }

        return redirect('/admin', 303);
    }

    /** Ajoute un co-organisateur, ou change son mot de passe s'il existe déjà. Réservé à l'admin principal. */
    public function saveTeamMember(Request $request)
    {
        if (! AdminAuth::isAdmin($request)) {
            return $this->toLogin();
        }
        if (! AdminAuth::isOwner($request) || ! $this->validCsrf($request)) {
            return redirect('/admin#equipe', 303);
        }
        $name = AdminAuth::normalizeName((string) $request->input('username', ''));
        $password = (string) $request->input('password', '');
        if ($name === '' || mb_strlen($name) > AdminAuth::NAME_MAX) {
            self::flash($request, false, "Choisis un nom d'utilisateur de 1 à ".AdminAuth::NAME_MAX.' caractères.', 'equipe');
        } elseif ($name === AdminAuth::normalizeName(AdminAuth::ownerName())) {
            self::flash($request, false, "Ce nom est celui de l'administrateur principal : choisis-en un autre.", 'equipe');
        } elseif (mb_strlen($password) < AdminAuth::PASSWORD_MIN) {
            self::flash($request, false, 'Le mot de passe doit faire au moins '.AdminAuth::PASSWORD_MIN.' caractères.', 'equipe');
        } else {
            $account = Admin::where('username', $name)->first();
            if ($account) {
                $account->update(['password_hash' => AdminAuth::hash($password)]);
                $text = "Mot de passe de « {$name} » changé.";
            } else {
                Admin::create(['username' => $name, 'password_hash' => AdminAuth::hash($password),
                    'created_by' => AdminAuth::current($request), 'created_at' => ReplyStore::now()]);
                $text = "« {$name} » peut maintenant se connecter à /admin.";
            }
            self::flash($request, true, $text, 'equipe');
        }

        return redirect('/admin#equipe', 303);
    }

    public function deleteTeamMember(Request $request, int $id)
    {
        if (! AdminAuth::isAdmin($request)) {
            return $this->toLogin();
        }
        if (AdminAuth::isOwner($request) && $this->validCsrf($request) && ($account = Admin::find($id))) {
            $account->delete();
            self::flash($request, true, "« {$account->username} » n'a plus accès à l'administration.", 'equipe');
        }

        return redirect('/admin#equipe', 303);
    }

    /** Anti-injection de formules dans Excel : « =… », « +… », « -… », « @… » restent du texte. */
    private static function csvSafe(mixed $value): mixed
    {
        return is_string($value) && preg_match('/^\s*[=+\-@]/u', $value) ? "'".$value : $value;
    }

    private function csv(array $header, iterable $rows, string $filename): StreamedResponse
    {
        return response()->streamDownload(function () use ($header, $rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");  // BOM : Excel ouvre le fichier en UTF-8.
            fputcsv($out, $header, ';', '"', '');
            foreach ($rows as $row) {
                fputcsv($out, array_map([self::class, 'csvSafe'], $row), ';', '"', '');
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=utf-8']);
    }

    private static function yesNo(mixed $value): string
    {
        return $value ? 'Oui' : 'Non';
    }

    public function exportHouseholds(Request $request)
    {
        if (! AdminAuth::isAdmin($request)) {
            return $this->toLogin();
        }
        $rows = Rsvp::orderBy('created_at')->orderBy('id')->get()->map(fn (Rsvp $r) => [
            $r->first_name, $r->last_name, self::yesNo($r->attending), $r->adults, $r->children, self::yesNo($r->gluten),
            self::yesNo($r->lactose), self::yesNo($r->nuts), self::yesNo($r->vegetarian), self::yesNo($r->vegan),
            $r->other_allergies ?? '', $r->message ?? '', Event::localTime($r->created_at, 'Y-m-d H:i:s'),
        ]);

        return $this->csv(['Prénom', 'Nom', 'Présent', 'Adultes', 'Enfants', 'Gluten', 'Lactose', 'Fruits à coque',
            'Végétarien', 'Vegan', 'Autres allergies', 'Message', 'Date réponse'], $rows, 'bikini-rsvp-foyers.csv');
    }

    public function exportPeople(Request $request)
    {
        if (! AdminAuth::isAdmin($request)) {
            return $this->toLogin();
        }
        $rows = [];
        foreach (array_reverse(Replies::load()) as $reply) {
            foreach (Replies::people($reply) as $p) {
                $rows[] = ["{$reply['rsvp']->first_name} {$reply['rsvp']->last_name}", $p['name'], $p['child'] ? 'Enfant' : 'Adulte',
                    ...array_map(fn ($key) => self::yesNo(in_array($key, $p['diets'], true)), RsvpForm::dietKeys()), $p['note'] ?? ''];
            }
        }

        return $this->csv(['Foyer', 'Personne', 'Âge', ...array_column(RsvpForm::DIETS, 1), 'Précision'], $rows, 'bikini-rsvp-personnes.csv');
    }
}
