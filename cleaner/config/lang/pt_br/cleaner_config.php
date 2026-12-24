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
 * @package    cleaner_config
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

$string['name'] = 'Nome da configuração';
$string['names'] = 'Itens de configuração a excluir';
$string['names_desc'] = 'Lista de nomes de itens de configuração, um por linha, que serão excluídos se coincidirem. Use o curinga % para coincidir vários nomes. As alterações de um item que coincide também saem do relatório de alterações de configuração, assim como as de toda configuração que guarda um segredo.';
$string['pluginname'] = 'Excluir configurações';
$string['preview'] = 'Itens de configuração que seriam excluídos';
$string['previewempty'] = 'Nenhum item de configuração corresponde aos nomes e valores acima.';
$string['previewmore'] = 'Mais itens de configuração correspondem do que os mostrados aqui; a limpeza também os exclui.';
$string['privacy:metadata'] = 'O plugin de limpeza de configurações não armazena nenhum dado pessoal.';
$string['vals'] = 'Valores de configuração a excluir';
$string['vals_desc'] = 'Lista de valores de itens de configuração, um por linha, que serão excluídos se forem encontrados em qualquer item de configuração. Use o curinga % para coincidir vários valores. A prévia abaixo lista um item que coincide só pelo valor quando esse valor não é um segredo; os secretos são excluídos do mesmo jeito.';
$string['value'] = 'Valor de configuração a excluir';
