<?php

namespace App\Http\Controllers;

use App\Models\Guest;
use App\Support\AdminAuth;
use App\Support\ReplyStore;
use App\Support\RsvpForm;
use App\Support\Site;
use App\Support\SubmissionToken;
use Illuminate\Http\Request;

class RsvpController extends Controller
{
    private const EXPIRED = 'La session a expiré. Vérifie ta réponse puis renvoie-la.';

    private const FORM_EXPIRED = 'Ce formulaire a expiré. Tu peux maintenant le renvoyer.';

    private const SAVE_FAILED = "L'enregistrement a échoué. Ta saisie est conservée ; réessaie dans un instant.";

    /** Page du formulaire. $mode : create (invité), edit (lien personnel) ou admin (ajout par un organisateur). */
    public function formPage(Request $request, array $state, array $errors = [], int $status = 200,
        string $mode = 'create', ?string $token = null, ?string $submissionToken = null)
    {
        if (in_array($mode, ['create', 'admin'], true)) {
            $submissionToken = $submissionToken ?: SubmissionToken::make();
        }
        $labels = RsvpForm::BANNED_NAMES;
        ksort($labels);

        return response()->view('rsvp', [
            'state' => $state, 'errors' => $errors, 'diets' => RsvpForm::DIETS, 'max_guests' => RsvpForm::MAX_GUESTS,
            'police_message' => RsvpForm::policeMessage(), 'police_template' => RsvpForm::POLICE_TEMPLATE,
            'banned_names' => implode(' ', array_keys($labels)), 'banned_labels' => $labels,
            'mode' => $mode, 'edit_token' => $token, 'submission_token' => $submissionToken,
            'existing_token' => $mode === 'create' ? $this->cookieToken($request) : null,
            'form_action' => ['create' => '/rsvp', 'admin' => '/admin/ajouter'][$mode] ?? "/reponse/{$token}",
        ], $status);
    }

    private function closedPage(Request $request, int $status = 200)
    {
        return response()->view('closed', ['edit_token' => $this->cookieToken($request), 'state' => null], $status);
    }

    public function create(Request $request)
    {
        if ($this->registrationsClosed()) {
            return $this->closedPage($request);
        }

        return $this->formPage($request, RsvpForm::newState());
    }

    public function store(Request $request)
    {
        $form = $request->post();
        $state = RsvpForm::readState($form);
        if (! $this->validCsrf($request)) {
            return $this->formPage($request, $state, ['form' => self::EXPIRED], 403);
        }
        if ($this->registrationsClosed()) {
            return $this->closedPage($request, 403);
        }
        $submission = $form['submission_token'] ?? '';
        $receipt = SubmissionToken::receipt($submission);
        if (! $receipt) {
            return $this->formPage($request, $state, ['form' => self::FORM_EXPIRED], 400);
        }
        if (RsvpForm::applyAction($state, (string) ($form['action'] ?? ''))) {
            return $this->formPage($request, $state, submissionToken: $submission);
        }
        if ($errors = RsvpForm::validate($state)) {
            return $this->formPage($request, $state, $errors, 422, submissionToken: $submission);
        }
        [$result, $token] = ReplyStore::create($receipt, $state);
        if ($result === 'error') {
            return $this->formPage($request, $state, ['form' => self::SAVE_FAILED], 503, submissionToken: $submission);
        }
        $request->session()->put(['reply_saved' => true, 'reply_edited' => false]);
        $response = redirect('/merci', 303);
        if ($token) {  // Un double envoi garde le lien obtenu lors du premier envoi.
            $request->session()->put('reply_token', $token);
            $response->withCookie($this->editCookie($token));
        }

        return $response;
    }

    public function thanks(Request $request)
    {
        if (! $request->session()->get('reply_saved')) {
            return redirect('/rsvp', 303);
        }

        return view('thanks', [
            'edit_token' => $request->session()->get('reply_token') ?: $this->cookieToken($request),
            'edited' => $request->session()->get('reply_edited', false),
        ]);
    }

    public function edit(Request $request, string $token)
    {
        [, $rsvp] = $this->findReply($token);
        if (! $rsvp) {
            return response()->view('not_found', [], 404);
        }
        $state = RsvpForm::stateFromReply($rsvp, Guest::where('rsvp_id', $rsvp->id)->orderBy('position')->get());
        if ($this->registrationsClosed()) {
            return view('closed', ['edit_token' => null, 'state' => $state, 'diet_labels' => RsvpForm::dietLabels()]);
        }

        return $this->formPage($request, $state, mode: 'edit', token: $token)->withCookie($this->editCookie($token));
    }

    public function update(Request $request, string $token)
    {
        $form = $request->post();
        $state = RsvpForm::readState($form);
        if (! $this->validCsrf($request)) {
            return $this->formPage($request, $state, ['form' => self::EXPIRED], 403, 'edit', $token);
        }
        if ($this->registrationsClosed()) {
            return $this->closedPage($request, 403);
        }
        if (RsvpForm::applyAction($state, (string) ($form['action'] ?? ''))) {
            return $this->formPage($request, $state, mode: 'edit', token: $token);
        }
        if ($errors = RsvpForm::validate($state)) {
            return $this->formPage($request, $state, $errors, 422, 'edit', $token);
        }
        $result = ReplyStore::update($token, $state);
        if ($result === 'missing') {
            return response()->view('not_found', [], 404);
        }
        if ($result === 'error') {
            return $this->formPage($request, $state, ['form' => self::SAVE_FAILED], 503, 'edit', $token);
        }
        $request->session()->put(['reply_saved' => true, 'reply_token' => $token, 'reply_edited' => true]);

        return redirect('/merci', 303)->withCookie($this->editCookie($token));
    }

    /** Réponse saisie par un organisateur pour un invité (même si les inscriptions sont fermées). */
    public function adminCreate(Request $request)
    {
        if (! AdminAuth::isAdmin($request)) {
            return redirect('/admin/login', 303);
        }

        return $this->formPage($request, RsvpForm::newState(), mode: 'admin');
    }

    public function adminStore(Request $request)
    {
        if (! AdminAuth::isAdmin($request)) {
            return redirect('/admin/login', 303);
        }
        $form = $request->post();
        $state = RsvpForm::readState($form);
        if (! $this->validCsrf($request)) {
            return $this->formPage($request, $state, ['form' => 'La session a expiré. Vérifie la saisie puis renvoie-la.'], 403, 'admin');
        }
        $submission = $form['submission_token'] ?? '';
        $receipt = SubmissionToken::receipt($submission);
        if (! $receipt) {
            return $this->formPage($request, $state, ['form' => self::FORM_EXPIRED], 400, 'admin');
        }
        if (RsvpForm::applyAction($state, (string) ($form['action'] ?? ''))) {
            return $this->formPage($request, $state, mode: 'admin', submissionToken: $submission);
        }
        if ($errors = RsvpForm::validate($state)) {
            return $this->formPage($request, $state, $errors, 422, 'admin', submissionToken: $submission);
        }
        [$result, $token] = ReplyStore::create($receipt, $state, AdminAuth::current($request));
        if ($result === 'error') {
            return $this->formPage($request, $state,
                ['form' => "L'enregistrement a échoué. La saisie est conservée ; réessaie dans un instant."], 503, 'admin', submissionToken: $submission);
        }
        $name = trim($state['first_name']).' '.trim($state['last_name']);
        AdminController::flash($request, true, $token
            ? "Réponse de {$name} ajoutée. Son lien personnel pour la modifier : ".Site::baseUrl()."/reponse/{$token}"
            : "Réponse de {$name} déjà enregistrée (double envoi ignoré).");

        return redirect('/admin', 303);
    }
}
