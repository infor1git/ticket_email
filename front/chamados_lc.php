<?php
/*
 * Página pública: consulta de chamados por e-mail (via API GLPI)
 */

global $CFG_GLPI;

$SECURITY_STRATEGY = 'no_check';
include('../inc/includes.php');

if (!defined('GLPI_ROOT')) {
   define('GLPI_ROOT', dirname(__DIR__));
}

require_once GLPI_CONFIG_DIR . '/config_lab.php';

if ((int)$CFG_GLPI['use_anonymous_helpdesk'] === 0) {
   Html::redirect($CFG_GLPI["root_doc"] . "/front/central.php");
}

/**
 * Busca usuário pelo e-mail usando a API GLPI (/search/User)
 */
function getUserIdByEmailFromApi(string $email): ?array {
   $session_token = getSessionToken();
   if (!$session_token) {
      return null;
   }

   $headers = [
      'Content-Type: application/json',
      'Session-Token: ' . $session_token,
      'App-Token: ' . API_APP_TOKEN
   ];

   $url = GLPI_API_URL
        . '/search/User?range=0-0'
        . '&criteria[0][field]=5'
        . '&criteria[0][searchtype]=contains'
        . '&criteria[0][value]=^' . urlencode($email) . '$'
        . '&forcedisplay[0]=2&forcedisplay[1]=5&forcedisplay[2]=34&forcedisplay[3]=9'
        . '&forcedisplay[4]=3&forcedisplay[5]=70';

   $ch = curl_init($url);
   curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
   curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
   $response = curl_exec($ch);

   if (curl_errno($ch)) {
      error_log('Erro ao buscar usuário por e-mail: ' . curl_error($ch));
      curl_close($ch);
      killSessionToken($session_token);
      return null;
   }

   $data = json_decode($response, true);
   curl_close($ch);
   killSessionToken($session_token);

   if (!is_array($data) || ($data['count'] ?? 0) < 1) {
      return null;
   }

   $userData = $data['data'][0];

   return [
      'id'   => (int)($userData['2'] ?? 0),
      'name' => trim(($userData['9'] ?? '') . ' ' . ($userData['34'] ?? '')),
   ];
}

/**
 * Busca tickets do usuário via API (/User/{id}/Ticket) e separa em aberto / fechado
 */
function getUserTicketsFromApi(int $userId): array {
   global $CFG_GLPI;

   $session_token = getSessionToken();
   if (!$session_token) {
      return ['in_progress' => [], 'pending' => [], 'closed' => []];
   }

   $headers = [
      'Content-Type: application/json',
      'Session-Token: ' . $session_token,
      'App-Token: ' . API_APP_TOKEN,
   ];

   $url = GLPI_API_URL
        . '/search/Ticket?range=0-149'
        . '&order=DESC'
        . '&criteria[0][searchtype]=equals'
        . '&criteria[0][field]=66'
        . '&criteria[0][value]=' .$userId
        . '&criteria[0][link]=OR'
        . '&criteria[1][searchtype]=equals'
        . '&criteria[1][field]=4'
        . '&criteria[1][value]='. $userId
        . '&criteria[1][link]=OR';

   $ch = curl_init($url);
   curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
   curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);

   $response = curl_exec($ch);
   if (curl_errno($ch)) {
      error_log('Erro ao buscar tickets do usuário: ' . curl_error($ch));
      curl_close($ch);
      killSessionToken($session_token);
      return ['in_progress' => [], 'pending' => [], 'closed' => []];
   }

   $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
   curl_close($ch);
   killSessionToken($session_token);

   if ($httpCode < 200 || $httpCode >= 300) {
      error_log('Erro HTTP ao buscar tickets do usuário: ' . $httpCode . ' - ' . $response);
      return ['in_progress' => [], 'pending' => [], 'closed' => []];
   }

   $data = json_decode($response, true);
   if (!is_array($data) || ($data['count'] ?? 0) < 1) {
      return ['in_progress' => [], 'pending' => [], 'closed' => []];
   }

   $inProgress = []; // status 1,2,3
   $pending    = []; // status 4
   $closed     = []; // status 5,6

   $ticketData = $data['data'];

   foreach ($ticketData as $item) {
      $id = (int)($item['2'] ?? 0);
      if ($id <= 0) {
         continue;
      }

      $status  = (int)($item['12'] ?? 0);
      $name    = $item['1'] ?? '';
      // título vem em HTML, decodifica para texto legível
      $nameDec = html_entity_decode($name, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

      $email = trim($_GET['email'] ?? '');

      $ticket = [
         'id'   => $id,
         'name' => $nameDec,
         'date' => $item['15'] ?? '',
         'url'  => $CFG_GLPI['root_doc'] . '/front/ticket_lc.php?email='.urlencode($email).'&id=' . $id,
      ];

      if (in_array($status, [5, 6], true)) {
         $closed[] = $ticket;
      } elseif ($status === 4) {
         $pending[] = $ticket;
      } else { // 1,2,3
         $inProgress[] = $ticket;
      }
   }

   // Ordena cada seção por data de abertura (mais recente primeiro)
   usort($inProgress, function($a, $b) {
      return strtotime($b['date']) - strtotime($a['date']);
   });
   usort($pending, function($a, $b) {
      return strtotime($b['date']) - strtotime($a['date']);
   });
   usort($closed, function($a, $b) {
      return strtotime($b['date']) - strtotime($a['date']);
   });

   return [
      'in_progress' => $inProgress,
      'pending'     => $pending,
      'closed'      => $closed,
   ];
}

/* ----------- Controller ----------- */

$email = trim($_GET['email'] ?? '');

$backUrl = $CFG_GLPI['root_doc'] . '/front/chamado_lc.php';
if ($email !== '') {
   $backUrl .= '?email=' . urlencode($email);
}

$userId           = null;
$userName         = '';
$inProgressTickets = [];
$pendingTickets    = [];
$closedTickets     = [];

if ($email !== '') {
   $user = getUserIdByEmailFromApi($email);
   if ($user !== null && $user['id'] > 0) {
      $userId   = $user['id'];
      $userName = $user['name'];

      $tickets             = getUserTicketsFromApi($userId);
      $inProgressTickets = $tickets['in_progress'];
      $pendingTickets    = $tickets['pending'];
      $closedTickets     = $tickets['closed'];
   }
}

$tpl = Glpi\Application\View\TemplateRenderer::getInstance();
$tpl->display('chamados_lc.html.twig', [
   'email'              => $email,
   'user_id'            => $userId,
   'user_name'          => $userName,
   'in_progress_tickets'=> $inProgressTickets,
   'pending_tickets'    => $pendingTickets,
   'closed_tickets'     => $closedTickets,
   'back_url'           => $backUrl,
]);
