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
 * @package    local_datacleaner
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

$string['cachedef_courses'] = 'Cache de cursos';
$string['cachedef_schema'] = 'Cache de esquema';
$string['cascadedeletesettings'] = 'Configurações de exclusão em cascata';
$string['cleaning'] = 'Limpeza';
$string['disable'] = 'Desativar';
$string['enable'] = 'Ativar';
$string['enable_postwash'] = 'Ativar o pós-lavagem';
$string['enable_postwash_desc'] = 'Ative a tarefa de pós-lavagem para que ela rode depois que o limpador de dados terminar. A tarefa roda no horário agendado e executa as limpezas adicionais necessárias após a limpeza principal.';
$string['enabledisable'] = 'Ativado';
$string['error:explicitconfigphp'] = 'Defina local_datacleaner_allowexecution no config.php.';
$string['errordeletingdir'] = '-- ERRO -- Ocorreu um erro ao excluir o diretório: {$a}';
$string['generalsettings'] = 'Configurações gerais';
$string['info'] = '<p>Você pode configurar o que será limpo e como, depois que os dados forem clonados da produção. </p><p>Depois que o banco de dados e os dados do site são clonados para outro ambiente, um script de linha de comando executa a limpeza. Várias verificações garantem que ele não possa ser executado no ambiente de produção.</p>';
$string['manage'] = 'Gerenciar tarefas de limpeza';
$string['mismatch_threshold'] = 'Limite de divergência';
$string['mismatch_threshold_desc'] = 'O limpador de dados usa uma heurística para criar, no banco de dados, regras de exclusão em cascata que normalmente não existem. Antes de criar uma regra, ele verifica quantos registros violariam a relação em potencial. Esta configuração define o limite acima do qual a relação não é criada (o que também significa que os registros da tabela de destino não são excluídos). O limite é expresso como porcentagem do total de registros envolvidos. Se o total de registros de uma tabela for menor que 100, este valor é ignorado e qualquer conflito impede a criação da regra.';
$string['noplugins'] = 'Nenhum plugin de limpeza de dados encontrado.';
$string['notes'] = 'Observações';
$string['original_wwwroot'] = 'URL do site de produção';
$string['original_wwwroot_desc'] = 'O nome do host fica gravado nos dados de configuração da limpeza. Se o nome do host for o da produção, o limpador de dados não será executado. Se este dado estiver ausente, ele também não será executado.';
$string['pluginname'] = 'Limpador de dados';
$string['postwashcompleted'] = 'Tarefa de pós-lavagem concluída.';
$string['postwashrunning'] = 'Executando a tarefa de pós-lavagem...';
$string['postwashtask'] = 'Tarefa de pós-lavagem do limpador de dados';
$string['privacy:metadata'] = 'O plugin local limpador de dados não armazena nenhum dado pessoal.';
$string['progress'] = 'Progresso';
$string['resetbutton'] = 'Redefinir URL';
$string['scheduledtaskpostwasherror'] = 'Lavagem de dados abortada porque as verificações de segurança falharam. Veja os registros acima para mais detalhes.';
$string['sortorder'] = 'Ordem de execução';
$string['stage'] = 'Etapa da lavagem';
$string['stagepostwash'] = 'Pós-lavagem';
$string['stageprewash'] = 'Pré-lavagem';
$string['subplugintype_cleaner'] = 'Limpador de dados';
$string['subplugintype_cleaner_plural'] = 'Limpadores de dados';
