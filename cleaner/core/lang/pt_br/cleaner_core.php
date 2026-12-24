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
 * @package    cleaner_core
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

$string['deletemucfile'] = 'Excluir arquivo MUC';
$string['deletemucfile_desc'] = 'Exclui o arquivo de configuração dos caches (MUC) antes que a limpeza esvazie qualquer cache. Desmarque somente quando esse arquivo descrever os servidores de cache desta própria cópia: com o arquivo da produção, os esvaziamentos chegam aos servidores da produção quando a cópia consegue se conectar a eles.';
$string['keepmessages'] = 'Manter mensagens e notificações';
$string['keepmessages_desc'] = 'Define se a limpeza deixa as mensagens, as conversas e as notificações como estavam na produção.

* Desmarcado (o padrão): toda mensagem, notificação, marca de lida ou excluída, mensagem à espera do resumo por email e conversa individual ou consigo mesmo é removida, inclusive as dos administradores mantidos. A conversa de um grupo fica com seus membros, sem as mensagens.
* Marcado: todas ficam, com as palavras que os usuários escreveram uns aos outros.
* Em ambos os casos, os tokens de acesso OAuth 2 do site, os tokens de atualização das contas de sistema e os segredos de cliente OAuth 2 são removidos, e um administrador da cópia conecta de novo os serviços OAuth 2.
* Em ambos os casos, os provedores de IA, os gateways de SMS e os gateways de pagamento são desativados e têm a configuração esvaziada, e os segredos compartilhados do LTI são esvaziados; um administrador da cópia informa as chaves e ativa tudo de novo.
* Em ambos os casos, o servidor OAuth 2 do próprio site perde as chaves de assinatura e de criptografia, os tokens, os códigos de autorização, os consentimentos e os segredos de cliente, e todos os caches são limpos para que nenhum nó web guarde as chaves antigas. O núcleo cria chaves novas no primeiro uso; os clientes registrados ficam, e um administrador da cópia emite um segredo novo para cada um.
* Em ambos os casos, as chaves de assinatura do LTI 1.3 da atividade Ferramenta externa e do método de inscrição Publicar como ferramenta LTI são substituídas por chaves novas, e uma requisição assinada na cópia não é aceita com as chaves da produção; um parceiro LTI 1.3 da cópia lê a chave pública nova no endereço do conjunto de chaves da cópia.

**Exemplo**: deixe desmarcado em qualquer cópia usada por pessoas de fora da equipe de produção; marque só para reproduzir um problema de mensagens numa cópia tão restrita quanto a produção.';
$string['messageskept'] = 'As mensagens, as conversas e as notificações foram mantidas.';
$string['pluginname'] = 'Limpeza do núcleo';
$string['privacy:metadata'] = 'O plugin de limpeza do núcleo não armazena nenhum dado pessoal.';
$string['willclearintegrations'] = 'Desativará os provedores de IA, os gateways de SMS e os gateways de pagamento e esvaziará a configuração deles, esvaziará os segredos compartilhados do LTI e os segredos das instâncias de repositório e de portfólio, e excluirá os acessos a serviços externos guardados em preferências de usuário.';
$string['willclearmessages'] = 'Esvaziará as mensagens, as conversas e as notificações.';
$string['willclearoauth2server'] = 'Removerá as chaves, os tokens, os códigos de autorização, os consentimentos e os segredos de cliente do servidor OAuth 2 deste site, e limpará todos os caches.';
$string['willclearsecrets'] = 'Removerá os tokens OAuth 2 e os segredos de cliente do site, os tokens de acesso LTI e o registro do site.';
$string['willdeletemuc'] = 'Excluirá o arquivo MUC.';
$string['willpurgestores'] = 'Esvaziará os caches por estes armazenamentos de cache: {$a}.';
$string['willrenewltikeys'] = 'Substituirá as chaves de assinatura do LTI 1.3 da atividade Ferramenta externa e do método de inscrição Publicar como ferramenta LTI por chaves novas.';
$string['willtruncatetables'] = 'Esvaziará {$a} tabelas.';
$string['wouldclearintegrations'] = 'Desativaria estes provedores de IA, gateways de SMS e gateways de pagamento e esvaziaria a configuração deles, esvaziaria estes segredos do LTI, de repositórios e de portfólios, e excluiria estas preferências de usuário:';
$string['wouldclearmessages'] = 'Removeria estas mensagens, conversas e notificações:';
$string['wouldclearoauth2server'] = 'Removeria estas chaves e linhas do servidor OAuth 2 deste site, e limparia todos os caches:';
$string['wouldclearsecrets'] = 'Removeria ou esvaziaria estas credenciais do site:';
$string['woulddeletemuc'] = 'Excluiria o arquivo MUC.';
$string['wouldrenewltikeys'] = 'Substituiria estas chaves de assinatura do LTI 1.3 por chaves novas:';
$string['wouldtruncatetables'] = 'Esvaziaria {$a} tabelas.';
