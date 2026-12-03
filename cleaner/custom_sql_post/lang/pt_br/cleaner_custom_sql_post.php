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
 * @package    cleaner_custom_sql_post
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

$string['duplicateenvironments'] = 'Ambientes de mesmo nome compartilham uma única configuração de SQL, então o SQL salvo para um roda nos outros: {$a}. Dê a cada ambiente do Environment bar um nome próprio.';
$string['environmentsql'] = 'SQL por ambiente';
$string['environmentsqlnote'] = 'Instale o <a href="https://github.com/catalyst/moodle-local_envbar">local_envbar</a> para configurar instruções SQL por ambiente.';
$string['pluginname'] = 'Executar consulta personalizada no banco de dados na pós-lavagem';
$string['privacy:metadata'] = 'O plugin de consulta personalizada na pós-lavagem não armazena nenhum dado pessoal.';
$string['sql'] = 'SQL';
$string['sql_desc'] = 'SQL a executar no final da pós-lavagem em todos os ambientes. O SQL desta configuração e das configurações por ambiente só roda quando o config.php define $CFG->local_datacleaner_allowcustomsql = true; o SQL gravado para os outros ambientes é excluído pela limpeza, a menos que a matriz de ambientes mantenha os valores dos outros ambientes.';
$string['sqlenvironment'] = 'SQL para \'{$a}\'';
$string['sqlenvironment_desc'] = 'SQL a executar no final da pós-lavagem somente quando rodando neste ambiente (<a href="{$a->url}">{$a->text}</a>).';
$string['sqlenvironmenttext_desc'] = 'SQL a executar no final da pós-lavagem somente quando rodando neste ambiente ({$a}).';
