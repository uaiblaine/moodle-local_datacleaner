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
 * @package    cleaner_orphaned_sitedata
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

$string['backupfilemissing'] = 'O registro de arquivo de backup {$a} não tem arquivo armazenado para excluir; ignorado.';
$string['deletebackups'] = 'Excluir backups';
$string['deletebackups_desc'] = 'Exclui todos os backups (órfãos ou não) dos dados do site e da tabela de arquivos.';
$string['deletecachedfiles'] = 'Excluir arquivos em cache';
$string['deletecachedfiles_desc'] = 'Exclui todos os arquivos em cache.';
$string['deleteorphanedfiles'] = 'Excluir arquivos órfãos';
$string['deleteorphanedfiles_desc'] = 'Exclui os arquivos do repositório de arquivos ($CFG->filedir) que nenhum registro de arquivo do banco referencia. O destino dos backups automáticos não é varrido.';
$string['deletetmpfiles'] = 'Excluir arquivos temporários';
$string['deletetmpfiles_desc'] = 'Exclui todos os arquivos temporários.';
$string['pluginname'] = 'Limpeza de dados órfãos do site';
$string['privacy:metadata'] = 'O plugin de limpeza de dados órfãos do site não armazena nenhum dado pessoal.';
$string['willdeletebackups'] = 'Excluirá {$a} arquivo(s) de backup.';
$string['willdeleteorphanedfiles'] = 'Excluirá arquivo(s) órfão(s).';
$string['willdeletetemp'] = 'Excluirá arquivos temporários: {$a}';
$string['willpurgecache'] = 'Limpará o cache.';
$string['woulddeletebackups'] = 'Excluiria {$a} arquivo(s) de backup.';
$string['woulddeleteorphanedfiles'] = 'Excluiria arquivo(s) órfão(s).';
$string['woulddeletetemp'] = 'Excluiria arquivos temporários de: {$a}';
$string['wouldpurgecache'] = 'Limparia o cache.';
