<?php

namespace Mcp\Views;

/**
 * Page /oauth/authorize servie par cmem2 (décision C6) : connexion par code OTP courriel
 * (décision C1, via /auth/send-code et /auth/verify-code), puis écran de consentement (Loi 25).
 *
 * Le script est statique (aucune donnée interpolée) : la CSP l'autorise par son empreinte.
 * Les paramètres de la demande voyagent dans des champs cachés du formulaire, échappés.
 */
final class AuthorizePage
{
    private const SCOPE_LABELS = [
        'calendar.read'  => 'Lire vos calendriers et événements (les vôtres et ceux partagés avec vous)',
        'tasks.read'     => 'Lire vos tâches et vos projets',
        'calendar.write' => 'Créer, modifier et supprimer des événements (dans vos calendriers et ceux partagés avec vous en écriture)',
        'tasks.write'    => 'Créer, modifier et supprimer des tâches, y compris celles de vos projets (hors tâches chiffrées)',
        'offline_access' => 'Garder l\'accès sans vous redemander de vous connecter (jusqu\'à ce que vous le retiriez)',
    ];

    private const SCRIPT = <<<'JS'
(function () {
  var $ = function (id) { return document.getElementById(id); };
  var api = document.body.getAttribute('data-api');
  var email = '';
  function show(step) {
    ['step-email', 'step-code', 'step-consent'].forEach(function (s) { $(s).hidden = (s !== step); });
  }
  function msg(text) { $('msg').textContent = text || ''; }
  function post(path, body) {
    return fetch(api + path, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
      body: JSON.stringify(body)
    }).then(function (r) { return r.json().catch(function () { return {}; }).then(function (j) { return { status: r.status, body: j }; }); });
  }
  function errorText(res) {
    var e = (res.body && res.body.errors) || {};
    var code = e.code || e.error || e.error_code || '';
    if (res.status === 429) return 'Trop de tentatives. Réessayez dans quelques minutes.';
    if (code === 'CHALLENGE_REQUIRED') return 'Une vérification supplémentaire est demandée : connectez-vous d\'abord dans Cmemweb, puis recommencez.';
    if (code === 'EMAIL_NOT_VERIFIED') return 'Adresse non vérifiée : confirmez-la d\'abord dans Cmemweb.';
    if (code === 'ACCOUNT_PENDING_DELETION') return 'Ce compte est en cours de suppression.';
    if (code === 'INVALID_CODE') return 'Code incorrect ou expiré.';
    return (res.body && res.body.message) || 'Une erreur est survenue.';
  }
  $('form-email').addEventListener('submit', function (ev) {
    ev.preventDefault();
    email = $('email').value.trim();
    if (!email) return;
    msg('Envoi du code…');
    post('/auth/send-code', { email: email }).then(function (res) {
      if (res.status === 200) { msg(''); $('code-email').textContent = email; show('step-code'); $('code').focus(); }
      else msg(errorText(res));
    }).catch(function () { msg('Réseau indisponible.'); });
  });
  $('form-code').addEventListener('submit', function (ev) {
    ev.preventDefault();
    msg('Vérification…');
    post('/auth/verify-code', { email: email, code: $('code').value.trim() }).then(function (res) {
      var token = res.body && res.body.data && res.body.data.token;
      if (res.status === 200 && token) { msg(''); $('session_token').value = token; $('who').textContent = email; show('step-consent'); }
      else msg(errorText(res));
    }).catch(function () { msg('Réseau indisponible.'); });
  });
  $('restart').addEventListener('click', function () { msg(''); show('step-email'); });
  show('step-email');
})();
JS;

    public static function scriptHash(): string
    {
        return 'sha256-' . base64_encode(hash('sha256', self::SCRIPT, true));
    }

    private static function e(?string $s): string
    {
        return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    public static function render(array $req, array $client, string $apiBase): string
    {
        $name   = self::e($client['client_name'] ?: 'Une application');
        $host   = self::e((string) parse_url($req['redirect_uri'], PHP_URL_HOST));
        $scopes = '';
        $writes = '';
        foreach (explode(' ', $req['scope']) as $s) {
            $item = '<li>' . self::e(self::SCOPE_LABELS[$s] ?? $s) . '</li>';
            if (in_array($s, \Mcp\Services\McpConfig::WRITE_SCOPES, true)) {
                $writes .= $item;
            } else {
                $scopes .= $item;
            }
        }
        // Écriture demandée : case à cocher, décochée par défaut (C2) — sans elle, accès en lecture seule.
        $writeBox = $writes === '' ? '' : <<<HTML
    <fieldset class="write">
      <legend>Modifications (facultatif)</legend>
      <label><input type="checkbox" name="grant_write" value="1"> Permettre aussi à {$name} de :</label>
      <ul>{$writes}</ul>
      <p class="muted">Sans cette case, l'accès reste en lecture seule. Chaque modification est journalisée ; les suppressions vont à la corbeille (30 jours).</p>
    </fieldset>
HTML;
        $hidden = '';
        foreach ([
            'response_type'         => 'code',
            'client_id'             => $client['client_id'],
            'redirect_uri'          => $req['redirect_uri'],
            'state'                 => $req['state'],
            'code_challenge'        => $req['code_challenge'],
            'code_challenge_method' => 'S256',
            'scope'                 => $req['scope'],
            'resource'              => $req['resource'],
        ] as $k => $v) {
            if ($v !== null) {
                $hidden .= '<input type="hidden" name="' . $k . '" value="' . self::e((string) $v) . '">';
            }
        }

        $body = <<<HTML
<h1>Connecter {$name} à Cmemweb</h1>
<p class="muted">Demande venant de <strong>{$host}</strong>.</p>
<p id="msg" role="status" aria-live="polite"></p>

<section id="step-email">
  <form id="form-email">
    <label for="email">Votre adresse courriel Cmemweb</label>
    <input id="email" type="email" autocomplete="email" required>
    <button type="submit">Recevoir un code</button>
  </form>
</section>

<section id="step-code" hidden>
  <form id="form-code">
    <label for="code">Code reçu à <span id="code-email"></span></label>
    <input id="code" inputmode="numeric" autocomplete="one-time-code" required>
    <button type="submit">Valider</button>
    <button type="button" id="restart" class="link">Changer d'adresse</button>
  </form>
</section>

<section id="step-consent" hidden>
  <p>Connecté en tant que <strong id="who"></strong>.</p>
  <p><strong>{$name}</strong> demande la permission de :</p>
  <ul>{$scopes}</ul>
  <p class="notice">Les données lues (événements, tâches, projets, y compris ceux que d'autres personnes partagent avec vous)
  seront envoyées à Claude, un service d'Anthropic, pour répondre à vos demandes. Les tâches chiffrées de bout en bout restent illisibles.
  Vous pouvez retirer cet accès en tout temps dans Cmemweb (Applications connectées).</p>
  <form method="post" action="">
    {$hidden}
    <input type="hidden" id="session_token" name="session_token" value="">
{$writeBox}
    <button type="submit" name="decision" value="allow">Autoriser</button>
    <button type="submit" name="decision" value="deny" class="secondary">Refuser</button>
  </form>
</section>
HTML;
        return self::layout('Connecter ' . ($client['client_name'] ?: 'une application') . ' — Cmemweb', $body, $apiBase, true);
    }

    public static function error(string $title, string $message): string
    {
        return self::layout($title . ' — Cmemweb', '<h1>' . self::e($title) . '</h1><p>' . self::e($message) . '</p>', '', false);
    }

    private static function layout(string $title, string $body, string $apiBase, bool $withScript): string
    {
        $t      = self::e($title);
        $api    = self::e($apiBase);
        $script = $withScript ? '<script>' . self::SCRIPT . '</script>' : '';
        return <<<HTML
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>{$t}</title>
<style>
  :root { color-scheme: light dark; --fg: #1d1d1f; --bg: #f6f6f4; --card: #fff; --muted: #6b6b6b; --accent: #2f5d8a; --line: #dcdcd8; }
  @media (prefers-color-scheme: dark) { :root { --fg: #ececec; --bg: #161616; --card: #222; --muted: #a0a0a0; --accent: #7fb0e0; --line: #3a3a3a; } }
  body { margin: 0; font: 16px/1.5 system-ui, -apple-system, "Segoe UI", sans-serif; color: var(--fg); background: var(--bg); }
  main { max-width: 30rem; margin: 3rem auto; padding: 2rem; background: var(--card); border: 1px solid var(--line); border-radius: 10px; }
  h1 { font-size: 1.35rem; margin: 0 0 .5rem; }
  .muted { color: var(--muted); margin-top: 0; }
  label { display: block; margin: 1rem 0 .35rem; font-weight: 600; }
  fieldset.write { border: 1px solid var(--line); border-radius: 6px; margin: 1rem 0; }
  fieldset.write label { display: flex; gap: .5rem; align-items: center; }
  input[type=checkbox] { width: auto; }
  input { width: 100%; box-sizing: border-box; padding: .6rem .7rem; font: inherit; border: 1px solid var(--line); border-radius: 6px; background: transparent; color: inherit; }
  button { margin: 1rem .5rem 0 0; padding: .6rem 1.1rem; font: inherit; font-weight: 600; border: 0; border-radius: 6px; background: var(--accent); color: #fff; cursor: pointer; }
  button.secondary { background: transparent; color: var(--fg); border: 1px solid var(--line); }
  button.link { background: none; color: var(--accent); padding: 0; font-weight: 400; }
  .notice { font-size: .9rem; color: var(--muted); border-left: 3px solid var(--accent); padding-left: .8rem; }
  #msg { min-height: 1.5em; color: #b3261e; }
  ul { padding-left: 1.2rem; }
</style>
</head>
<body data-api="{$api}">
<main>
{$body}
</main>
{$script}
</body>
</html>
HTML;
    }
}
