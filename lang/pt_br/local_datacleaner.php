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

$string['cachedef_schema'] = 'Cache de esquema';
$string['customsqlrefused'] = 'SQL personalizado não executado: o config.php não define $CFG->{$a} = true;';
$string['customsqlwouldrefuse'] = 'O SQL personalizado não seria executado: o config.php não define $CFG->{$a} = true;';
$string['disable'] = 'Desativar';
$string['enable'] = 'Ativar';
$string['enable_postwash'] = 'Ativar o pós-lavagem';
$string['enable_postwash_desc'] = 'Ative a tarefa de pós-lavagem para que ela rode depois que o limpador de dados terminar. A tarefa roda no horário agendado e executa as limpezas adicionais necessárias após a limpeza principal.';
$string['enabledisable'] = 'Ativado';
$string['error:explicitconfigphp'] = 'Defina local_datacleaner_allowexecution no config.php.';
$string['error:isenvbarproduction'] = 'A URL deste site, {$a}, é a URL de produção da barra de ambiente (local_envbar).';
$string['error:isoriginalwwwroot'] = 'A URL deste site, {$a}, é a URL do site de produção gravada.';
$string['error:ispinnedwwwroot'] = 'A URL deste site, {$a}, é a URL do site de produção definida no config.php ($CFG->local_datacleaner_original_wwwroot).';
$string['error:nooriginalwwwroot'] = 'Nenhuma URL válida do site de produção está gravada. Visite a página de gestão do limpador de dados no site de produção ou fixe a URL no config.php com $CFG->local_datacleaner_original_wwwroot.';
$string['error:originalwwwrootfromproduction'] = 'Este é o site de produção: aqui a URL do site de produção só pode ser gravada como a URL deste próprio site.';
$string['error:originalwwwrootinvalid'] = 'A URL do site de produção precisa ser um endereço http ou https.';
$string['error:originalwwwrootpinned'] = 'O config.php define a URL do site de produção; ela não pode ser alterada aqui.';
$string['error:pinnedwwwrootinvalid'] = 'A URL do site de produção definida no config.php ($CFG->local_datacleaner_original_wwwroot) não é um endereço http ou https.';
$string['error:sqlversioncomment'] = 'O SQL contém um comentário executável do MySQL (/*! ... */ ou /*M! ... */), que o banco de dados executaria enquanto o limpador de dados o lê como comentário. Escreva a instrução sem os marcadores de comentário.';
$string['error:unsafetowash'] = 'A limpeza de dados se recusou a rodar: este site pode ser o de produção. Veja os motivos na saída.';
$string['error:washrunning'] = 'Outra limpeza de dados está em execução neste site. Aguarde o fim dela. Se nenhuma estiver rodando, uma limpeza interrompida deixou a trava: a trava local_datacleaner_wash expira sozinha uma semana depois de criada, ou você pode liberá-la na hora esvaziando as colunas owner e expires da linha dela na tabela lock_db (fábrica de travas do banco de dados).';
$string['errordeletingdir'] = '-- ERRO -- Ocorreu um erro ao excluir o diretório: {$a}';
$string['generalsettings'] = 'Configurações gerais';
$string['info'] = '<p>Você pode configurar o que será limpo e como, depois que os dados forem clonados da produção. </p><p>Depois que o banco de dados e os dados do site são clonados para outro ambiente, um script de linha de comando executa a limpeza. Várias verificações garantem que ele não possa ser executado no ambiente de produção.</p>';
$string['manage'] = 'Gerenciar tarefas de limpeza';
$string['mismatch_threshold'] = 'Limite de divergência';
$string['mismatch_threshold_desc'] = 'O limpador de dados usa uma heurística para criar, no banco de dados, regras de exclusão em cascata que normalmente não existem. Antes de criar uma regra, ele verifica quantos registros violariam a relação em potencial. Esta configuração define o limite acima do qual a relação não é criada (o que também significa que os registros da tabela de destino não são excluídos). O limite é expresso como porcentagem do total de registros envolvidos. Se o total de registros de uma tabela for menor que 100, este valor é ignorado e qualquer conflito impede a criação da regra.';
$string['noplugins'] = 'Nenhum plugin de limpeza de dados encontrado.';
$string['norecordedproduction'] = 'Nenhuma URL válida do site de produção está gravada, então toda limpeza é recusada. Somente no site de produção, grave o endereço dele com o botão abaixo. Em uma cópia, informe o endereço do site de produção nas configurações ou fixe-o no config.php.';
$string['original_wwwroot'] = 'URL do site de produção';
$string['original_wwwroot_desc'] = 'O endereço do site de produção, o único site que o limpador de dados nunca pode limpar.

- A limpeza se recusa a começar quando o endereço deste site é este, quando nenhum está gravado e no site que a barra de ambiente (local_envbar) indica como produção.
- O endereço é comparado apenas pelo host e pela porta, então o esquema, o caminho, as maiúsculas e minúsculas, o ponto final e a porta padrão não contam. Uma cópia precisa, portanto, ficar em outro host que o do site de produção.
- No site de produção a configuração só aceita o endereço do próprio site, então uma alteração feita lá nunca permite uma limpeza.
- Toda alteração fica registrada no relatório de alterações de configuração.
- O config.php pode fixar o endereço definindo $CFG->local_datacleaner_original_wwwroot com ele, o que prevalece sobre esta configuração e a deixa somente leitura.

**Exemplo**: https://moodle.example.edu';
$string['original_wwwroot_pinned'] = 'O config.php define este endereço ($CFG->local_datacleaner_original_wwwroot), então ele não pode ser alterado aqui.';
$string['otherproduction'] = 'O site de produção gravado é {$a}, diferente deste site. Em uma cópia, é assim que deve ser: não altere nada. Em um site de produção que mudou de endereço, grave o novo endereço em "URL do site de produção" nas configurações gerais: até lá, a verificação do endereço não protege este site.';
$string['pluginname'] = 'Limpador de dados';
$string['postwashcompleted'] = 'Tarefa de pós-lavagem concluída.';
$string['postwashrunning'] = 'Executando a tarefa de pós-lavagem...';
$string['postwashtask'] = 'Tarefa de pós-lavagem do limpador de dados';
$string['privacy:metadata'] = 'O plugin local limpador de dados não armazena nenhum dado pessoal.';
$string['productionrecorded'] = 'A URL deste site foi gravada como a URL do site de produção.';
$string['recordproduction'] = 'Gravar este site como o site de produção';
$string['resetbutton'] = 'Redefinir URL';
$string['scheduledtaskpostwasherror'] = 'Lavagem de dados abortada porque as verificações de segurança falharam. Veja os registros acima para mais detalhes.';
$string['sortorder'] = 'Ordem de execução';
$string['stage'] = 'Etapa da lavagem';
$string['stagepostwash'] = 'Pós-lavagem';
$string['stageprewash'] = 'Pré-lavagem';
$string['subplugintype_cleaner'] = 'Limpador de dados';
$string['subplugintype_cleaner_plural'] = 'Limpadores de dados';
