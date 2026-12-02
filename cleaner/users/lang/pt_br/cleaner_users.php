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

$string['keepprofiledata'] = 'Manter os dados de perfil dos usuários limpos';
$string['keepprofiledata_desc'] = 'Define se a limpeza deixa como estavam na produção os valores dos campos de perfil personalizados, as descrições das fotos de perfil e as trocas de endereço de email pendentes dos usuários que ela limpa.

* Desmarcado (o padrão): esses valores são removidos de todo usuário limpo.
* Marcado: eles ficam; nomes, endereços e os demais campos embaralhados são limpos do mesmo jeito.
* Em ambos os casos, os tokens de web service e de REST, as chaves privadas, os dispositivos móveis, os fatores de MFA, o histórico de senhas, os pedidos de redefinição de senha, os logins OAuth 2 vinculados e os tokens de atualização OAuth 2 dos usuários limpos são removidos.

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
