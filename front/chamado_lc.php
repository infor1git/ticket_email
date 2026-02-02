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

/** @var array $CFG_GLPI */
global $CFG_GLPI;

$SECURITY_STRATEGY = 'no_check'; // Anonymous access may be allowed by configuration.

include('../inc/includes.php');

if ((int)$CFG_GLPI['use_anonymous_helpdesk'] === 0) {
    Html::redirect($CFG_GLPI["root_doc"] . "/front/central.php");
}

$locations = (new Location())->find([], ['ORDER' => 'name ASC']);

// Buscar apenas grupos de nível 2
$groups = [];
$groupResults = $DB->request([
    'FROM'   => 'glpi_groups',
    'WHERE'  => ['level' => 2],
    'FIELDS' => ['id', 'name'],
    'ORDER'  => 'name ASC',
]);

foreach ($groupResults as $group) {
    $groups[] = [
        'id'   => $group['id'],
        'name' => $group['name'],
    ];
}

if (!isset($_SESSION['buscamail_token'])) {
    $_SESSION['buscamail_token'] = bin2hex(random_bytes(32));
}

// Define cookie para anonymous (funciona sem sessão)
setcookie('buscamail_token', $_SESSION['buscamail_token'], 0, '/', '', false, true);

$email_from_url = $_GET['email'] ?? '';

$consultaURL = $CFG_GLPI['root_doc'] . '/front/chamados_lc.php';
if ($email_from_url !== '') {
   $consultaURL .= '?email=' . urlencode($email_from_url);
}

Glpi\Application\View\TemplateRenderer::getInstance()->display(
   'chamado_lc.html.twig',
   [
      'card_md_width'   => true,
      'title'           => "Helpdesk",
      'locations'       => $locations,
      'groups'          => $groups,
      'buscamail_token' => $_SESSION['buscamail_token'],
      'email_from_url'  => $email_from_url,
      'consulta_url'    => $consultaURL,
   ]
);
