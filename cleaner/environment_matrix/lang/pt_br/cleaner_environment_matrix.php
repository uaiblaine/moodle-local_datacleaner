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
 * @package    cleaner_environment_matrix
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

$string['button_clear'] = 'Limpar';
$string['button_search'] = 'Buscar';
$string['configuration'] = 'configuração';
$string['configuration_help'] = '{$a}';
$string['existing_configuration'] = 'Configuração existente';
$string['keepotherenvironments'] = 'Manter os valores dos outros ambientes';
$string['keepotherenvironments_desc'] = 'Define se uma limpeza mantém os valores gravados na matriz para os ambientes diferentes do que está sendo limpo.

- Desligado (padrão): ao fim de cada limpeza os valores de todos os outros ambientes são excluídos da cópia limpa, então o banco dela deixa de guardá-los. Quando nenhum ambiente da matriz tem a URL da cópia, todos os valores gravados são excluídos.
- Ligado: a cópia limpa mantém os valores de todos os ambientes, como uma cópia da produção os guarda.
- A opção --reset dos scripts de linha de comando os exclui mesmo com isto ligado.

**Exemplo**: deixe desligado, a menos que a própria cópia limpa seja usada para editar a matriz de outros ambientes.';
$string['missingenvbar'] = 'Barra de ambiente ausente';
$string['optionspage'] = 'Opções da matriz de ambientes';
$string['pluginname'] = 'Matriz de ambientes';
$string['privacy:metadata'] = 'O plugin matriz de ambientes não armazena nenhum dado pessoal.';
$string['prodconfig_datacleanersettings'] = 'Configurações do limpador de dados';
$string['prodconfig_envbarsettings'] = 'Configurações da barra de ambiente';
$string['prodconfig_mismatch'] = 'A URL do site de produção do limpador de dados ({$a->original}) não coincide com a URL de produção da barra de ambiente ({$a->envbar}). Elas devem ser iguais para que a matriz de ambientes possa ser usada.';
$string['prodconfig_noenvbarprodwwwroot'] = 'A URL de produção da barra de ambiente não foi definida. Ela deve ser definida e coincidir com a URL do site de produção do limpador de dados para que a matriz de ambientes possa ser usada.';
$string['prodconfig_nooriginalwwwroot'] = 'A URL do site de produção do limpador de dados não foi definida. Ela deve ser definida e coincidir com a URL de produção da barra de ambiente para que a matriz de ambientes possa ser usada. Acessar a página do limpador de dados no site de produção a define automaticamente.';
$string['purgeorphans'] = 'Excluir os valores de ambientes removidos';
$string['purgeorphans_desc'] = '{$a} valores gravados pertencem a ambientes que a barra de ambiente não tem mais. A matriz não os mostra e nenhuma limpeza os aplica, mas o banco os mantém, e eles podem conter segredos copiados da produção.';
$string['refreshenvironments'] = 'Atualizar os ambientes';
$string['refreshenvironments_desc'] = 'A barra de ambiente tem ambientes que a matriz ainda não lista, ou renomeou algum. Atualize a matriz para mostrá-los.';
$string['search_placeholder'] = 'Busque um item de configuração pelo nome.';
$string['search_results'] = 'Resultados da busca';
