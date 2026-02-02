<?php

/**
 * ---------------------------------------------------------------------
 *
 * GLPI - Gestionnaire Libre de Parc Informatique
 *
 * http://glpi-project.org
 *
 * @copyright 2015-2024 Teclib' and contributors.
 * @copyright 2003-2014 by the INDEPNET Development Team.
 * @licence   https://www.gnu.org/licenses/gpl-3.0.html
 *
 * ---------------------------------------------------------------------
 *
 * LICENSE
 *
 * This file is part of GLPI.
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program.  If not, see <https://www.gnu.org/licenses/>.
 *
 * ---------------------------------------------------------------------
 */

 /**
  * @var array $CFG_GLPI
  * @var array $_UPOST
  */
 global $CFG_GLPI, $_UPOST;
 
 $SECURITY_STRATEGY = 'no_check'; // Anonymous access may be allowed by configuration.
 
 include('../inc/includes.php');

 if (!defined('GLPI_ROOT')) {
    define('GLPI_ROOT', dirname(__DIR__));
}

 require_once GLPI_CONFIG_DIR . '/config_lab.php';
 
 if (
     empty($_POST["_type"])
     || ($_POST["_type"] != "Helpdesk")
     || !$CFG_GLPI["use_anonymous_helpdesk"]
 ) {
     Session::checkRight("ticket", CREATE);
 }
 
 $track = new Ticket();

 // Função para subir um arquivo como Document via API
function anexarArquivoGLPI(string $file_name, string $file_tmp_path): ?array {
    $session_token = getSessionToken();
    if (!$session_token) {
        return null;
    }

    $headers = [
        'Session-Token: ' . $session_token,
        'App-Token: ' . API_APP_TOKEN,
    ];

    $postfields = [
        'uploadManifest' => json_encode(['input' => ['name' => $file_name]]),
        'filename'       => curl_file_create($file_tmp_path, mime_content_type($file_tmp_path), $file_name),
    ];

    $ch = curl_init(GLPI_API_URL . '/Document/');
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $postfields);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);

    $response  = curl_exec($ch);
    $httpCode  = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlError = curl_error($ch);
    curl_close($ch);

    killSessionToken($session_token);

    if ($httpCode < 200 || $httpCode >= 300) {
        error_log('GLPI Document upload error: HTTP ' . $httpCode . ' - ' . $response . ' - ' . $curlError);
        return null;
    }

    $data = json_decode($response, true);
    return is_array($data) ? $data : null;
}

// Função para associar Document a Ticket
function associarAnexoGLPI(int $ticket_id, int $doc_id): ?array {
    $session_token = getSessionToken();
    if (!$session_token) {
        return null;
    }

    $headers = [
        'Content-Type: application/json',
        'Session-Token: ' . $session_token,
        'App-Token: ' . API_APP_TOKEN,
    ];

    $body = [
        'input' => [
            [
                'items_id'     => $ticket_id,
                'itemtype'     => 'Ticket',
                'documents_id' => $doc_id,
            ],
        ],
    ];

    $ch = curl_init(GLPI_API_URL . '/Document_Item/');
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);

    $response  = curl_exec($ch);
    $httpCode  = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlError = curl_error($ch);
    curl_close($ch);

    killSessionToken($session_token);

    if ($httpCode < 200 || $httpCode >= 300) {
        error_log('GLPI Document_Item error: HTTP ' . $httpCode . ' - ' . $response . ' - ' . $curlError);
        return null;
    }

    $data = json_decode($response, true);
    return is_array($data) ? $data : null;
}
 
// Security check
 if (empty($_POST) || (count($_POST) == 0)) {
     Html::redirect($CFG_GLPI["root_doc"] . "/front/helpdesk.public.php");
 }
 
 if (isset($_POST["_type"]) && ($_POST["_type"] == "Helpdesk")) {
     Html::nullHeader(Ticket::getTypeName(Session::getPluralNumber()));
 } else if ($_POST["_from_helpdesk"]) {
     Html::helpHeader(__('Simplified interface'));
 } else {
     Html::header(__('Simplified interface'), '', $_SESSION["glpiname"], "helpdesk", "tracking");
 }
 
 if (isset($_POST['_actors']) && is_string($_POST['_actors'])) {
     try {
         $_POST['_actors'] = json_decode($_UPOST['_actors'], true, 512, JSON_THROW_ON_ERROR);
     } catch (\JsonException $e) {
         $_POST['_actors'] = [];
     }
 }
 
if (isset($_POST['add'])) {
     if (!$CFG_GLPI["use_anonymous_helpdesk"]) {
         $track->check(-1, CREATE, $_POST);
     } else {
         $track->getEmpty();
     }
     $_POST['check_delegatee'] = false;
 
    // Process new fields
    // Requerente
    if (!empty($_POST['requester_email_alt'])) {
        // Requerente (Email Solicitante)
        $requesterEmail = $_POST['requester_email_alt'];
        $requesterId    = (int)($_POST['observer_id'] ?? 0); // ID detectado no JS para o email_alt
        $requesterName  = $_POST['requester_name'] ?? '';
        $phone          = $_POST['requester_phone'] ?? '';

        if ($requesterId > 0) {
            // Usuário GLPI existente como requerente
            $_POST['_users_id_requester'] = $requesterId;
            $_POST['_users_id_requester_notif']['use_notification'] = 1;
        } else {
            // Requerente anônimo com e-mail alternativo
            $_POST['_users_id_requester'] = 0;
            $_POST['_users_id_requester_notif']['use_notification'] = 1;
            $_POST['_users_id_requester_notif']['alternative_email'][0] = $requesterEmail;
        }

        $extraInfo = "";
        if (!empty($requesterName)) {
            $extraInfo .= "<b>Nome do Solicitante:</b> " . $requesterName . '<br>';
        }
        // aqui mantém o email do solicitante na descrição para referência
        $extraInfo .= "<b>E-mail do Solicitante:</b> " . $requesterEmail . '<br>';
        if (!empty($phone)) {
            $extraInfo .= "<b>Telefone:</b> " . $phone . '<br>';
        }

        if (!empty($extraInfo)) {
            $_POST['content'] = $extraInfo . '<br>' . ($_POST['content'] ?? '');
        }
    }

    // Observador:
    if (!empty($_POST['requester_email'])) {
        $observerEmail = $_POST['requester_email'];
        $observerId    = (int)($_POST['requester_id'] ?? 0);

        if ($observerId > 0) {
            // Usuário GLPI existente como observador
            $_POST['_users_id_observer'] = $observerId;
            $_POST['_users_id_observer_notif']['use_notification'] = 1;
        } else {
            // Observador anônimo via e-mail
            $_POST['_users_id_observer'] = 0;
            $_POST['_users_id_observer_notif']['use_notification'] = 1;
            $_POST['_users_id_observer_notif']['alternative_email'][0] = $observerEmail;
        }
    }
    
    if (!empty($_POST['location_id'])) {
        $_POST['locations_id'] = $_POST['location_id'];
     } 

     if (!empty($_POST['group_id'])) {
        $_POST['_groups_id_requester'] = $_POST['group_id'];
        $_POST['_groups_id_requester_notif']['use_notification'] = 0;
    }

    $attachmentIds = [];

    // Verifica se há anexos
    if (!empty($_FILES['attachments'])
        && isset($_FILES['attachments']['name'])
        && is_array($_FILES['attachments']['name'])) {

        $files = $_FILES['attachments'];

        for ($i = 0; $i < count($files['name']); $i++) {
            if (empty($files['name'][$i])) {
                continue;
            }
            if (!isset($files['error'][$i]) || $files['error'][$i] !== UPLOAD_ERR_OK) {
                continue;
            }

            $fileTmpPath = $files['tmp_name'][$i];
            $fileName    = basename($files['name'][$i]);

            $attachmentData = anexarArquivoGLPI($fileName, $fileTmpPath);
            if ($attachmentData !== null && isset($attachmentData['id'])) {
                $attachmentIds[] = (int)$attachmentData['id'];
            } else {
                // loga erro mas não quebra o ticket
                error_log('Falha ao anexar arquivo via API GLPI: ' . $fileName);
            }
        }
    }

    // Força origem da requisição = LabApoio (ID 9)
    $_POST['requesttypes_id'] = 9;

    if ($track->add($_POST)) {
    // Captura o ID do ticket criado
    $ticketId = $track->fields['id'];

    // Associa anexos, se houver (mantém seu código atual)
    if (!empty($attachmentIds)) {
        foreach ($attachmentIds as $docId) {
            associarAnexoGLPI($ticketId, $docId);
        }
    }

    // Para interface autenticada mantém comportamento padrão
    if (empty($_POST['_type']) || $_POST['_type'] !== 'Helpdesk') {
        if ($_SESSION['glpibackcreated'] && Ticket::canView()) {
            Html::redirect($track->getLinkURL());
        }
        Html::back();
        exit;
    }

    // Para Helpdesk anônimo: renderiza página de confirmação com Twig
    $ticket_link = $CFG_GLPI['url_base'] . '/front/ticket.form.php?id=' . (int)$ticketId;
    $back_link = $CFG_GLPI['url_base'] . '/front/chamado_lc.php?email=' . $observerEmail;
    $consultar_link = $CFG_GLPI['url_base'] . '/front/chamados_lc.php?email=' . $observerEmail;

    $tpl = new \Glpi\Application\View\TemplateRenderer();
    $tpl->display('chamado_lc_sucesso.html.twig', [
        'ticket_id'   => $ticketId,
        'ticket_link' => $ticket_link,
        'back_link' => $back_link,
        'consultar_link' => $consultar_link,
    ]);
    exit;
    }
    
    Html::nullFooter();
} else { // reload display form
     $track->showFormHelpdesk(Session::getLoginUserID());
     Html::helpFooter();
}
 