<?php
/**
 * Envio de documentos via API, sem checagem de sessão (uso público na tela LabApoio)
 */

$SECURITY_STRATEGY = 'no_check';
include('../inc/includes.php');

if (!defined('GLPI_ROOT')) {
   define('GLPI_ROOT', dirname(__DIR__));
}

require_once GLPI_CONFIG_DIR . '/config_lab.php';

/**
 * Helper GET API GLPI (reaproveita padrão do ticket_lc)
 */
function glpiApiGetDoc(string $endpoint): ?array {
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
      error_log('Erro GLPI API GET (document_send_lc) ' . $endpoint . ': ' . curl_error($ch));
      curl_close($ch);
      killSessionToken($session_token);
      return null;
   }

   $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
   curl_close($ch);
   killSessionToken($session_token);

   if ($httpCode < 200 || $httpCode >= 300) {
      error_log('HTTP ' . $httpCode . ' em GLPI API GET (document_send_lc) ' . $endpoint . ' - ' . $response);
      return null;
   }

   $data = json_decode($response, true);
   return is_array($data) ? $data : null;
}

/**
 * Envia o arquivo físico para o cliente
 */
function sendFileInline(string $fullpath, string $filename, ?string $mime = null): void {
   if (!file_exists($fullpath)) {
      header($_SERVER['SERVER_PROTOCOL'] . ' 404 Not Found');
      echo 'Arquivo não encontrado.';
      exit;
   }

   if ($mime === null || $mime === '') {
      $finfo = @finfo_open(FILEINFO_MIME_TYPE);
      if ($finfo) {
         $mime = finfo_file($finfo, $fullpath) ?: 'application/octet-stream';
         finfo_close($finfo);
      } else {
         $mime = 'application/octet-stream';
      }
   }

   $filesize = filesize($fullpath);

   // Limpa buffers antes de enviar
   if (ob_get_length()) {
      @ob_end_clean();
   }

   header('Content-Description: File Transfer');
   header('Content-Type: ' . $mime);
   // inline para exibir em navegador quando possível (pdf, imagem, etc)
   header('Content-Disposition: inline; filename="' . basename($filename) . '"');
   header('Content-Transfer-Encoding: binary');
   header('Expires: 0');
   header('Cache-Control: must-revalidate, post-check=0, pre-check=0');
   header('Pragma: public');
   header('Content-Length: ' . $filesize);

   readfile($fullpath);
   exit;
}

/**
 * Fluxo principal: ?docid=ID
 */

$docid = isset($_GET['docid']) ? (int)$_GET['docid'] : 0;
if ($docid <= 0) {
   header($_SERVER['SERVER_PROTOCOL'] . ' 400 Bad Request');
   echo 'Parâmetro docid inválido.';
   exit;
}

// Busca metadados do documento via API
$docData = glpiApiGetDoc('/Document/' . $docid);
if (!$docData) {
   header($_SERVER['SERVER_PROTOCOL'] . ' 404 Not Found');
   echo 'Documento não encontrado.';
   exit;
}

$filepath = $docData['filepath'] ?? '';
$filename = $docData['filename'] ?? ($docData['name'] ?? ('Documento_' . $docid));
$mime     = $docData['mime'] ?? null;

if ($filepath === '') {
   header($_SERVER['SERVER_PROTOCOL'] . ' 404 Not Found');
   echo 'Arquivo não disponível.';
   exit;
}

// GLPI_DOC_DIR aponta para a raiz de documentos; filepath já traz subpasta/nome
$fullpath = GLPI_DOC_DIR . '/' . $filepath;

sendFileInline($fullpath, $filename, $mime);
