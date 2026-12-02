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
 * @package    cleaner_cron
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

$string['deletemetadata'] = 'Limpar metadados';
$string['deletemetadata_desc'] = 'Limpa os metadados relacionados ao cron, como bloqueios, atraso após falha e horários de início.';
$string['pluginname'] = 'Limpador do cron';
$string['privacy:metadata'] = 'O plugin limpador do cron não armazena nenhum dado pessoal.';
$string['rescheduletasks'] = 'Reagendar tarefas';
$string['rescheduletasks_desc'] = 'Redefine o próximo horário de execução de cada tarefa de acordo com a sua configuração.';
$string['scheduledtasks'] = 'Tarefas agendadas';
$string['scheduledtasks_desc'] = 'Selecione as tarefas agendadas a executar durante uma limpeza.';
$string['taskaction'] = 'Ação sobre as tarefas';
$string['taskaction_desc'] = 'O que fazer com as tarefas agendadas selecionadas após a limpeza.<br/><b>Observação:</b> executar as tarefas imediatamente é considerado experimental. Pode não funcionar; nesse caso, escolha executá-las no próximo cron.';
$string['taskaction_immediate'] = 'Executar as tarefas selecionadas imediatamente';
$string['taskaction_nextcron'] = 'Executar as tarefas selecionadas no próximo cron';
$string['taskaction_none'] = 'Não fazer nada';
