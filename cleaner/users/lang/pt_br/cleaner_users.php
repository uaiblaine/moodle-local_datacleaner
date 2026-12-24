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
 * @package    cleaner_users
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

$string['keepkeptusersmfa'] = 'Manter os fatores de MFA dos usuários mantidos';
$string['keepkeptusersmfa_desc'] = 'Define se a limpeza deixa como estavam na produção os fatores de autenticação em várias etapas (MFA) dos usuários que ela não limpa.

* Desmarcado (o padrão): todo fator de MFA, código pendente e registro de verificação de todo usuário é removido, inclusive dos usuários mantidos.
* Marcado: os usuários mantidos (administradores do site enquanto "Manter administradores do site sem alteração" estiver marcado, e os usuários em "Nomes de usuário que não são administradores do site") ficam com os seus; os fatores dos usuários limpos e dos usuários que não existem mais são removidos do mesmo jeito.
* Em ambos os casos, os tokens de web service e de REST, as chaves privadas, os dispositivos móveis, o histórico de senhas, os pedidos de redefinição de senha, os logins OAuth 2 vinculados e os tokens de atualização OAuth 2 de todos os usuários são removidos.

**Exemplo**: marque numa cópia que exige MFA, para que os administradores mantidos ainda consigam entrar; deixe desmarcado, e desligue a ferramenta de MFA nesse ambiente pela matriz de ambientes, numa cópia entregue a um fornecedor.

Vale só quando a ferramenta de MFA está instalada.';
$string['keepprofiledata'] = 'Manter os dados de perfil dos usuários limpos';
$string['keepprofiledata_desc'] = 'Define se a limpeza deixa como estavam na produção os valores dos campos de perfil personalizados, as descrições das fotos de perfil, as trocas de endereço de email pendentes e os endereços de email de notificação e de backpack dos usuários que ela limpa.

* Desmarcado (o padrão): esses valores são removidos de todo usuário limpo.
* Marcado: eles ficam; nomes, endereços e os demais campos embaralhados são limpos do mesmo jeito.
* Em ambos os casos, os tokens de web service e de REST, as chaves privadas, os dispositivos móveis, o histórico de senhas, os pedidos de redefinição de senha, os logins OAuth 2 vinculados, os tokens de atualização OAuth 2 e as conexões de backpack de todos os usuários são removidos, e os fatores de MFA também (veja "Manter os fatores de MFA dos usuários mantidos").
* Em ambos os casos, os usuários limpos perdem o nome como autor dos arquivos que enviaram, as mensagens SMS enviadas a eles, as linhas nos logs de versões antigas do Moodle e o endereço IP no log padrão.

**Exemplo**: deixe desmarcado numa cópia entregue a desenvolvedores ou a um fornecedor; marque numa cópia interna em que testadores conferem um relatório baseado num campo de perfil personalizado.

Administradores do site (enquanto "Manter administradores do site sem alteração" estiver marcado) e os usuários em "Nomes de usuário que não são administradores do site" nunca são limpos, qualquer que seja esta configuração.';
$string['keepsiteadmins'] = 'Manter administradores do site sem alteração';
$string['keepsiteadmins_desc'] = 'Marque para não alterar as contas e os dados dos administradores do site.';
$string['keepusernames'] = 'Nomes de usuário que não são administradores do site';
$string['keepusernames_desc'] = 'Lista, separada por vírgulas, de nomes de usuário que não são administradores do site e devem ficar intocados.';
$string['pluginname'] = 'Embaralhar dados de usuários';
$string['privacy:metadata'] = 'O plugin de embaralhamento de dados de usuários não armazena nenhum dado pessoal.';
$string['willclearrows'] = 'Removendo as credenciais, os segredos e os dados de perfil dos usuários limpos...';
$string['wouldclearrows'] = 'Removeria ou esvaziaria estas linhas dos {$a} usuários limpos:';
$string['wouldscramble'] = 'Embaralharia os nomes, a instituição, o endereço e os campos de localidade de {$a} usuários.';
