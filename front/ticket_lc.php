<?php
/*
 * Página pública: visualização detalhada de um ticket (timeline)
 */

global $CFG_GLPI;

$SECURITY_STRATEGY = 'no_check';
include('../inc/includes.php');

if (!defined('GLPI_ROOT')) {
   define('GLPI_ROOT', dirname(__DIR__));
}

require_once GLPI_CONFIG_DIR . '/config_lab.php';

$ticketId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($ticketId <= 0) {
   die('Ticket inválido.');
}

$email = trim($_GET['email'] ?? '');

/**
 * Helper para chamadas GET na API GLPI
 */
function glpiApiGet(string $endpoint): ?array {
   $session_token = getSessionToken();
   if (!$session_token) {
      return null;
   }

   $headers = [
      'Content-Type: application/json',
      'Session-Token: ' . $session_token,
      'App-Token: ' . API_APP_TOKEN,
   ];

   $ch = curl_init(GLPI_API_URL . $endpoint);
   curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
   curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);

   $response = curl_exec($ch);
   if (curl_errno($ch)) {
      error_log('Erro GLPI API GET ' . $endpoint . ': ' . curl_error($ch));
      curl_close($ch);
      killSessionToken($session_token);
      return null;
   }

   $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
   curl_close($ch);
   killSessionToken($session_token);

   if ($httpCode < 200 || $httpCode >= 300) {
      error_log('HTTP ' . $httpCode . ' em GLPI API GET ' . $endpoint . ' - ' . $response);
      return null;
   }

   $data = json_decode($response, true);
   return is_array($data) ? $data : null;
}

function glpiApiGetSearch(string $endpoint){
   $session_token = getSessionToken();
   if (!$session_token) {
      return null;
   }

   $headers = [
      'Content-Type: application/json',
      'Session-Token: ' . $session_token,
      'App-Token: ' . API_APP_TOKEN,
   ];

   $ch = curl_init(GLPI_API_URL . $endpoint);
   curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
   curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);

   $response = curl_exec($ch);
   if (curl_errno($ch)) {
      error_log('Erro GLPI API GET ' . $endpoint . ': ' . curl_error($ch));
      curl_close($ch);
      killSessionToken($session_token);
      return null;
   }

   $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
   curl_close($ch);
   killSessionToken($session_token);

   if ($httpCode < 200 || $httpCode >= 300) {
      error_log('HTTP ' . $httpCode . ' em GLPI API GET ' . $endpoint . ' - ' . $response);
      return null;
   }

   return json_decode($response, true);
}

/**
 * Helper para chamadas POST na API GLPI
 */
function glpiApiPost($endpoint, $payload){
   $session_token = getSessionToken();
   if (!$session_token) {
      return null;
   }

   $headers = [
      'Content-Type: application/json',
      'Session-Token: ' . $session_token,
      'App-Token: ' . API_APP_TOKEN,
   ];

   $ch = curl_init(GLPI_API_URL . $endpoint);
   curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
   curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
   curl_setopt($ch, CURLOPT_POST, true);
   curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));

   $response = curl_exec($ch);
   if (curl_errno($ch)) {
      error_log('Erro GLPI API POST ' . $endpoint . ': ' . curl_error($ch));
      curl_close($ch);
      killSessionToken($session_token);
      return null;
   }

   $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
   curl_close($ch);
   killSessionToken($session_token);

   if ($httpCode < 200 || $httpCode >= 300) {
      error_log('HTTP ' . $httpCode . ' em GLPI API POST ' . $endpoint . ': ' . $response);
      return null;
   }

   $data = json_decode($response, true);
   return is_array($data) ? $data : null;
}

/**
 * Helper para chamadas PATCH na API GLPI (update ticket)
 */
function glpiApiPatch($endpoint, $payload){
   $session_token = getSessionToken();
   if (!$session_token) {
      return null;
   }

   $headers = [
      'Content-Type: application/json',
      'Session-Token: ' . $session_token,
      'App-Token: ' . API_APP_TOKEN,
   ];

   $ch = curl_init(GLPI_API_URL . $endpoint);
   curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
   curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
   curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'PATCH');
   curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));

   $response = curl_exec($ch);
   if (curl_errno($ch)) {
      error_log('Erro GLPI API PATCH ' . $endpoint . ': ' . curl_error($ch));
      curl_close($ch);
      killSessionToken($session_token);
      return null;
   }

   $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
   curl_close($ch);
   killSessionToken($session_token);

   if ($httpCode < 200 || $httpCode >= 300) {
      error_log('HTTP ' . $httpCode . ' em GLPI API PATCH ' . $endpoint . ': ' . $response);
      return null;
   }

   $data = json_decode($response, true);
   return is_array($data) ? $data : null;
}

/**
 * Função para subir um arquivo como Document via API
 */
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

/**
 * Função para associar Document a Ticket
 */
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

/**
 * Resolve nome de usuário pela API (cache simples em memória)
 */
function getUserNameById(int $userId): string {
   static $cache = [];

   if ($userId <= 0) {
      return '';
   }
   if (isset($cache[$userId])) {
      return $cache[$userId];
   }

   $u = glpiApiGet('/User/' . $userId);
   if (!$u) {
      $cache[$userId] = '';
      return '';
   }

   $name = trim(($u['firstname'] ?? '') . ' ' . ($u['realname'] ?? ''));
   if ($name === '') {
      $name = $u['name'] ?? '';
   }
   $cache[$userId] = $name;

   return $name;
}

/**
 * Normaliza valor vindo da search (scalar ou array) em array de IDs inteiros
 */
function normalizeUserIds($value): array {
   $ids = [];

   if (is_array($value)) {
      foreach ($value as $v) {
         $id = (int)$v;
         if ($id > 0) {
            $ids[] = $id;
         }
      }
   } else {
      $id = (int)$value;
      if ($id > 0) {
         $ids[] = $id;
      }
   }

   return array_values(array_unique($ids));
}

/**
 * Calcula URL atual (para redirect pós-POST)
 */
function currentUrl(): string {
   $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
   $host   = $_SERVER['HTTP_HOST'] ?? 'localhost';
   $uri    = $_SERVER['REQUEST_URI'] ?? ('/front/ticket_lc.php?id=' . $GLOBALS['ticketId']);
   return $scheme . '://' . $host . $uri;
}

/**
 * Carrega dados básicos mínimos para poder postar followup (observerId)
 */
function getObserverIdForTicket(int $ticketId): int {
   $dataSearch = glpiApiGetSearch(
      '/search/Ticket?criteria[0][field]=2&criteria[0][searchtype]=equals'
      . '&forcedisplay[0]=66'
      . '&criteria[0][link]=AND&criteria[0][value]=' . $ticketId
   );

   $ticketSearchRows = $dataSearch['data'] ?? [];
   $ticketSearch     = $ticketSearchRows[0] ?? [];
   $observerIds      = normalizeUserIds($ticketSearch['66'] ?? null);

   return $observerIds[0] ?? 0;
}

/**
 * Ajusta URLs internas de documentos (document.send.php -> document_send_lc.php)
 */
function rewriteDocumentUrls(string $html): string {
   if ($html === '') {
      return $html;
   }

   // substitui qualquer ocorrência de document.send.php pelo novo endpoint público
   return str_replace('document.send.php', 'document.send_lc.php', $html);
}

/* ------------------------ TRATAMENTO DO POST ------------------- */

$followup_error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

   // --- VERIFICAÇÃO DE SEGURANÇA ---
   // Consulta rápida para verificar o status atual antes de permitir a edição
   $checkTicket = glpiApiGetSearch('/Ticket/' . $ticketId);
   $currentStatusCheck = isset($checkTicket['status']) ? (int)$checkTicket['status'] : 0;

   // Status 6 = Fechado
   if ($currentStatusCheck === 6) {
      $followup_error = 'Chamado Fechado. Caso necessário abra um novo chamado.';
   } 
   // Se NÃO estiver fechado, processa normalmente (código original dentro do else)
   else {
      // 1) Apenas anexar arquivos (sem comentário)
      if (isset($_POST['attach_only_submit']) && (int)($_POST['attach_only_submit']) === 1) {

         $attachmentIds = [];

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
                  error_log('Falha ao anexar arquivo via API GLPI (attach_only): ' . $fileName);
               }
            }
         }

         if (!empty($attachmentIds)) {
            foreach ($attachmentIds as $docId) {
               associarAnexoGLPI($ticketId, $docId);
            }
         }

         header('Location: ' . currentUrl());
         exit;
      }

      // 2) Followup + anexos
      if (isset($_POST['followup_submit']) && !empty($_POST['_from_ticket_lc']) && (int)$_POST['_from_ticket_lc'] === 1) {

         $nomeForm   = trim($_POST['followup_nome'] ?? '');
         $comentario = trim($_POST['followup_comentario'] ?? '');

         if ($nomeForm !== '' && $comentario !== '') {
            $observerIdPost = getObserverIdForTicket($ticketId);

            $conteudoFollowup = "<b>Nome:</b> " . $nomeForm . "<br><br>" . $comentario;

            // Anexos junto com followup
            $attachmentIds = [];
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
                     error_log('Falha ao anexar arquivo via API GLPI (followup): ' . $fileName);
                  }
               }
            }

            $payload = [
               'input' => [
                  'items_id'   => $ticketId,
                  'itemtype'   => 'Ticket',
                  'content'    => $conteudoFollowup,
                  'is_private' => 0,
                  'users_id'   => $observerIdPost
               ]
            ];

            $resultFollowup = glpiApiPost('/Ticket/' . $ticketId . '/ITILFollowup', $payload);

            if ($resultFollowup !== null) {

               if (!empty($attachmentIds)) {
                  foreach ($attachmentIds as $docId) {
                     associarAnexoGLPI($ticketId, $docId);
                  }
               }

               $currentStatus = (int)($_POST['ticket_status'] ?? 0);
               $currentReason = trim($_POST['ticket_pendencia_motivo'] ?? '');

               if ($currentStatus === 4) {
                  $motivosAlvo = [
                     'Retorno Solicitante',
                     'Indisponibilidade Contato',
                     'Validação Solicitante'
                  ];

                  if (in_array($currentReason, $motivosAlvo, true)) {
                     $patchPayload = [
                        'input' => [
                           'status' => 2
                        ]
                     ];
                     glpiApiPatch('/Ticket/' . $ticketId, $patchPayload);
                  }
               }

               header('Location: ' . currentUrl());
               exit;
            } else {
               $followup_error = 'Não foi possível registrar o comentário. Tente novamente em alguns instantes.';
            }
         } else {
            $followup_error = 'Informe seu nome e o comentário antes de enviar.';
         }
      }
   }
}

/* ------------------------ A PARTIR DAQUI, CÓDIGO ORIGINAL ------------------ */

// 1. Ticket (dados principais)
$ticketData = glpiApiGet('/Ticket/' . $ticketId . '?alt=media');
if ($ticketData === null) {
   die('Não foi possível carregar o ticket.');
}

// 1.1. Search para obter campos 5 (técnico) e 66 (observador)
$dataSearch = glpiApiGetSearch(
   '/search/Ticket?criteria[0][field]=2&criteria[0][searchtype]=equals'
   . '&forcedisplay[0]=2&forcedisplay[1]=4&forcedisplay[2]=5&forcedisplay[3]=66&forcedisplay[4]=64&forcedisplay[5]=12&forcedisplay[6]=400'
   . '&criteria[0][link]=AND&criteria[0][value]=' . $ticketId
);

$ticketSearchRows = $dataSearch['data'] ?? [];
$ticketSearch     = $ticketSearchRows[0] ?? [];

// IDs de requerente
$requesterId = (int)($ticketData['users_id_recipient'] ?? 0);

// múltiplos observadores / técnicos
$observerIds = normalizeUserIds($ticketSearch['66'] ?? null);
$assignedIds = normalizeUserIds($ticketSearch['5']  ?? null);

// compatibilidade com campos simples
$observerId = $observerIds[0] ?? 0;
$assignedId = $assignedIds[0] ?? 0;

// 2. Followups
$followups = glpiApiGet('/Ticket/' . $ticketId . '/ITILFollowup');
$followups = is_array($followups) ? $followups : [];

// 3. Tarefas
$tasks = glpiApiGet('/Ticket/' . $ticketId . '/TicketTask');
$tasks = is_array($tasks) ? $tasks : [];

// 4. Solução
$solutionRaw = glpiApiGet('/Ticket/' . $ticketId . '/ITILSolution');
$solutions = [];
if (is_array($solutionRaw)) {
   if (isset($solutionRaw[0])) {
      $solutions = $solutionRaw;
   } elseif (!empty($solutionRaw['id'])) {
      $solutions = [$solutionRaw];
   }
}

// 5. Documentos
$docItems = glpiApiGet('/Ticket/' . $ticketId . '/Document_Item');
$docItems = is_array($docItems) ? $docItems : [];

$documents = [];
foreach ($docItems as $di) {
   if (empty($di['documents_id'])) {
      continue;
   }
   $docId = (int)$di['documents_id'];
   if ($docId <= 0) {
      continue;
   }
   $docData = glpiApiGet('/Document/' . $docId);
   if (!$docData) {
      continue;
   }

   $documents[] = [
      'id'       => $docId,
      'name'     => $docData['name'] ?? ('Documento ' . $docId),
      'filename' => $docData['filename'] ?? '',
      'mime'     => $docData['mime'] ?? '',
      'url'      => $CFG_GLPI['root_doc'] . '/front/document.send_lc.php?docid=' . $docId,
      'date'     => $di['date_creation']
   ];
}

// header do ticket
$requesterName = getUserNameById($requesterId);

// monta nomes múltiplos de analistas/observadores
$assignedNames = [];
foreach ($assignedIds as $aid) {
   $n = getUserNameById($aid);
   if ($n !== '') {
      $assignedNames[] = $n;
   }
}

$observerNames = [];
foreach ($observerIds as $oid) {
   $n = getUserNameById($oid);
   if ($n !== '') {
      $observerNames[] = $n;
   }
}

$status     = (int)($ticketSearch['12'] ?? 0);
$statusName = null;

if ($status === 1) {
   $statusName = 'Novo';
} elseif ($status === 2) {
   $statusName = 'Em Atendimento';
} elseif ($status === 3) {
   $statusName = 'Planejado';
} elseif ($status === 4) {
   $statusName = 'Pendente';
} elseif ($status === 5) {
   $statusName = 'Aguardando Validação';
} elseif ($status === 6) {
   $statusName = 'Fechado';
} else {
   $statusName = 'Indefinido';
}

$pendeciaMotivo = $ticketSearch['400'] ?? null;

$ticket_header = [
   'id'               => $ticketId,
   'name'             => html_entity_decode($ticketData['name'] ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
   'status'           => $status,
   'status_name'      => $statusName,
   'date'             => $ticketData['date'] ?? '',
   'closedate'        => $ticketData['closedate'] ?? '',
   'solvedate'        => $ticketData['solvedate'] ?? '',
   'requester_id'     => $requesterId,
   'requester_name'   => $requesterName,
   'observer_id'      => $observerId,
   'observer_ids'     => $observerIds,
   'observer_names'   => $observerNames,
   'assigned_id'      => $assignedId,
   'assigned_ids'     => $assignedIds,
   'assigned_name'    => getUserNameById($assignedId),
   'assigned_names'   => $assignedNames,
   'pendencia_motivo' => $pendeciaMotivo,
];

/**
 * Lado do balão: requerente ou QUALQUER observador -> direita, demais -> esquerda
 */
function getMessageSide(int $requesterId, array $observerIds, ?int $authorId): string {
   if (!$authorId) {
      return 'left';
   }

   if ($authorId === $requesterId) {
      return 'right';
   }

   if (in_array($authorId, $observerIds, true)) {
      return 'right';
   }

   return 'left';
}

$timeline = [];

// Abertura
$openingContent = html_entity_decode($ticketData['content'] ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$openingContent = rewriteDocumentUrls($openingContent);

$timeline[] = [
   'datetime' => $ticketData['date'] ?? '',
   'type'     => 'opening',
   'title'    => 'Abertura do chamado',
   'content'  => $openingContent,
   'author'   => $requesterName !== '' ? $requesterName : 'Requerente',
   'side'     => getMessageSide($requesterId, $observerIds, $requesterId),
];

// Followups públicos
foreach ($followups as $f) {
   if (!empty($f['is_private'])) {
      continue;
   }
   $authorId   = (int)($f['users_id'] ?? 0);
   $authorName = getUserNameById($authorId);
   $timeline[] = [
      'datetime' => $f['date'] ?? '',
      'type'     => 'followup',
      'title'    => 'Acompanhamento',
      'content'  => rewriteDocumentUrls(
                html_entity_decode($f['content'] ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
             ),
      'author'   => $authorName !== '' ? $authorName : ($f['user_name'] ?? 'Usuário'),
      'side'     => getMessageSide($requesterId, $observerIds, $authorId),
   ];
}

// Tarefas públicas
foreach ($tasks as $t) {
   if (!empty($t['is_private'])) {
      continue;
   }
   $authorId   = (int)($t['users_id'] ?? 0);
   $authorName = getUserNameById($authorId);
   $timeline[] = [
      'datetime'   => $t['date'] ?? '',
      'plannedate' => $t['begin'] ?? '',
      'type'       => 'task',
      'title'      => 'Tarefa',
      'content'    => rewriteDocumentUrls(
                  html_entity_decode($t['content'] ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
               ),
      'author'     => $authorName !== '' ? $authorName : ($t['user_name'] ?? 'Técnico'),
      'side'       => getMessageSide($requesterId, $observerIds, $authorId),
   ];
}

// Soluções
foreach ($solutions as $sol) {
   if (empty($sol['content'])) {
      continue;
   }
   $authorId   = (int)($sol['users_id'] ?? 0);
   $authorName = getUserNameById($authorId);
   $timeline[] = [
      'datetime' => $sol['date'] ?? ($ticketData['solvedate'] ?? ''),
      'type'     => 'solution',
      'title'    => 'Solução',
      'content'  => rewriteDocumentUrls(
                html_entity_decode($sol['content'] ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
             ),
      'author'   => $authorName !== '' ? $authorName : ($sol['user_name'] ?? 'Técnico'),
      'side'     => getMessageSide($requesterId, $observerIds, $authorId),
   ];
}

// Documentos
foreach ($documents as $doc) {
   $timeline[] = [
      'datetime' => $doc['date'] ?? '',
      'type'     => 'document',
      'title'    => 'Anexo',
      'content'  => '',
      'author'   => $doc['name'] ?: 'Anexo',
      'side'     => 'left',
      'document' => $doc,
   ];
}

// Ordenar por data/hora
usort($timeline, function (array $a, array $b): int {
   return strcmp($a['datetime'] ?? '', $b['datetime'] ?? '');
});

$backUrl = $CFG_GLPI['root_doc'] . '/front/chamado_lc.php';
if ($email !== '') {
   $backUrl .= '?email=' . urlencode($email);
}

$ticketsUrl = $CFG_GLPI['root_doc'] . '/front/chamados_lc.php';
if ($email !== '') {
   $ticketsUrl .= '?email=' . urlencode($email);
}

$requestUrl = $CFG_GLPI['root_doc'] . '/front/ticket_lc.php';
if ($email !== '') {
   $requestUrl .= '?email=' . urlencode($email);
}

if ($ticketId > 0) {
   $requestUrl .= '&id=' . $ticketId;
}

$tpl = Glpi\Application\View\TemplateRenderer::getInstance();
$tpl->display('ticket_lc.html.twig', [
   'ticket'         => $ticket_header,
   'timeline'       => $timeline,
   'documents'      => $documents,
   'back_url'       => $backUrl,
   'tickets_url'    => $ticketsUrl,
   'followup_error' => $followup_error,
   'request_url'    => $requestUrl,
]);
