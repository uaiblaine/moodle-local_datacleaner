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
 * @package    cleaner_completion
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

$string['categories'] = 'Categorias';
$string['categories_desc'] = 'As categorias de cursos cujos cursos têm os dados de conclusão excluídos.

- Com categorias selecionadas, os cursos dessas categorias são limpos, exceto os listados em "Cursos a ignorar".
- Sem categoria selecionada e com "Cursos a ignorar" preenchido, todos os cursos são limpos, exceto os listados.
- Sem categoria selecionada e com "Cursos a ignorar" vazio, nada é limpo.

**Exemplo**: selecione "Arquivo 2024" para excluir os dados de conclusão apenas dos cursos dessa categoria.';
$string['category'] = 'Categoria';
$string['coursename'] = 'Nome completo do curso cuja conclusão será mantida';
$string['courses'] = 'Cursos a ignorar';
$string['courses_desc'] = 'Nomes curtos dos cursos que nunca devem ser limpos, um por linha.';
$string['deleteactivitycompletion'] = 'Excluir conclusão de atividades';
$string['deleteactivitycompletion_desc'] = 'Exclui a conclusão de atividades e o registro de quem visualizou cada atividade.';
$string['deletecoursecompletion'] = 'Excluir conclusão de cursos';
$string['deletecoursecompletion_desc'] = 'Exclui a conclusão de cursos.';
$string['pluginname'] = 'Limpar conclusão';
$string['privacy:metadata'] = 'O plugin de limpeza de conclusão não armazena nenhum dado pessoal.';
