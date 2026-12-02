<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Language strings (Brazilian Portuguese).
 *
 * @package    cleaner_replace_urls
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

$string['cleanconfig'] = 'Substituir nas tabelas de configuração';
$string['cleanconfig_desc'] = 'Ativa a substituição de URLs nas tabelas config e config_plugins.';
$string['cleantext'] = 'Substituir em campos de banco de dados text / varchar';
$string['cleantext_desc'] = 'Ativa a substituição de URLs em todas as colunas do banco de dados dos tipos text e varchar.';
$string['cleanwysiwyg'] = 'Substituir em elementos wysiwyg';
$string['cleanwysiwyg_desc'] = 'Ativa a substituição de URLs em todos os campos do editor de texto formatado.';
$string['newsiteurl'] = 'Nova URL do site';
$string['newsiteurl_desc'] = 'A URL do site com os dados limpos. Deixe em branco para usar o wwwroot atual.';
$string['origsiteurl'] = 'URL original do site';
$string['origsiteurl_desc'] = 'A URL do site de produção. Deixe em branco para usar a URL de produção do local_envbar, se disponível.';
$string['pluginname'] = 'Substituir URLs';
$string['privacy:metadata'] = 'O plugin de substituição de URLs não armazena nenhum dado pessoal.';
$string['skiptables'] = 'Tabelas a ignorar';
$string['skiptables_desc'] = 'Nomes das tabelas a ignorar, separados por vírgula. Por exemplo: user, log, config.';
$string['urlsfromenvbar'] = 'O local_envbar está instalado. A URL de produção (<strong>{$a}</strong>) e o wwwroot atual serão usados automaticamente se os campos abaixo ficarem em branco.';
