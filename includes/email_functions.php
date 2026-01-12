<?php
/**
 * FDB - Fonctions d'envoi d'emails
 * Utilise Brevo (ex-Sendinblue) pour l'envoi d'emails
 */

if (!defined('FDB_ROOT')) { die('Accès direct interdit'); }

// Charger BrevoMailer
require_once dirname(FDB_ROOT) . '/shared/includes/BrevoMailer.php';

/**
 * Envoie un email via Brevo
 *
 * @param string $destinataire Email du destinataire
 * @param string $objet Objet de l'email
 * @param string $message_html Message en HTML
 * @param string|null $message_texte Message texte brut (optionnel)
 * @return array ['success' => bool, 'error' => string|null]
 */
function fdb_envoyer_email($destinataire, $objet, $message_html, $message_texte = null) {
    try {
        $mailer = new BrevoMailer();

        $options = [];
        if ($message_texte) {
            $options['textContent'] = $message_texte;
        }
        $options['replyTo'] = 'operationnel@protectioncivile64.org';

        $result = $mailer->send(
            $destinataire,
            $objet,
            $message_html,
            'Fêtes de Bayonne - PC64',
            'no-reply@protectioncivile64.org',
            $options
        );

        if ($result['success']) {
            error_log("FDB Email: Envoyé via Brevo à $destinataire (messageId: " . ($result['messageId'] ?? 'N/A') . ")");
        } else {
            error_log("FDB Email: Erreur Brevo - " . ($result['error'] ?? 'inconnue') . " (destinataire: $destinataire)");
        }

        return $result;

    } catch (Exception $e) {
        $error = "Erreur email: " . $e->getMessage();
        error_log("FDB Email: $error (destinataire: $destinataire)");
        return ['success' => false, 'error' => $error];
    }
}

/**
 * Génère le HTML de l'email de confirmation des disponibilités
 *
 * @param array $membre Données du bénévole
 * @param array $questions Questions avec leurs choix
 * @param array $reponses Réponses du bénévole
 * @param int $annee Année de l'édition
 * @return string HTML de l'email
 */
function fdb_generer_email_confirmation($membre, $questions, $reponses, $annee) {
    $html = '
    <!DOCTYPE html>
    <html>
    <head>
        <meta charset="UTF-8">
        <style>
            body { font-family: Arial, sans-serif; line-height: 1.6; color: #333; max-width: 600px; margin: 0 auto; }
            .header { background: #003d7a; color: white; padding: 20px; text-align: center; }
            .header h1 { margin: 0; font-size: 22px; }
            .content { padding: 20px; }
            .question { margin-bottom: 20px; }
            .question-title { font-weight: bold; color: #003d7a; margin-bottom: 8px; }
            .reponses { background: #f5f5f5; padding: 10px 15px; border-radius: 6px; }
            .reponse-item { padding: 4px 0; }
            .check { color: #28a745; }
            .footer { background: #f0f0f0; padding: 15px; text-align: center; font-size: 12px; color: #666; }
        </style>
    </head>
    <body>
        <div class="header">
            <h1>Fêtes de Bayonne ' . $annee . '</h1>
            <p style="margin: 5px 0 0; opacity: 0.9;">Confirmation de vos disponibilités</p>
        </div>
        <div class="content">
            <p>Bonjour <strong>' . htmlspecialchars($membre['prenom']) . '</strong>,</p>
            <p>Nous avons bien enregistré vos disponibilités pour les Fêtes de Bayonne ' . $annee . '. Voici le récapitulatif :</p>
    ';

    foreach ($questions as $q) {
        $html .= '<div class="question">';
        $html .= '<div class="question-title">' . htmlspecialchars($q['titre']) . '</div>';
        $html .= '<div class="reponses">';

        if ($q['type'] === 'text') {
            $texte = $reponses[$q['id']]['text'] ?? '';
            if ($texte) {
                $html .= '<div class="reponse-item">' . nl2br(htmlspecialchars($texte)) . '</div>';
            } else {
                $html .= '<div class="reponse-item" style="color: #999; font-style: italic;">Non renseigné</div>';
            }
        } else {
            $has_response = false;
            foreach ($q['choix'] as $c) {
                if (isset($reponses[$q['id']][$c['id']])) {
                    $html .= '<div class="reponse-item"><span class="check">✓</span> ' . htmlspecialchars($c['libelle']) . '</div>';
                    $has_response = true;
                }
            }
            if (!$has_response) {
                $html .= '<div class="reponse-item" style="color: #999; font-style: italic;">Aucune sélection</div>';
            }
        }

        $html .= '</div></div>';
    }

    $html .= '
            <p style="margin-top: 25px;">Vous pouvez modifier vos réponses à tout moment en retournant sur le formulaire.</p>
            <p>À très bientôt !<br><strong>L\'équipe Fêtes de Bayonne - PC64</strong></p>
        </div>
        <div class="footer">
            Protection Civile des Pyrénées-Atlantiques<br>
            Cet email a été envoyé automatiquement, merci de ne pas y répondre.
        </div>
    </body>
    </html>
    ';

    return $html;
}
