# Analytics da Aevin Clinic

Painel privado em PHP, sem banco de dados, conectado à Google Analytics Data API.

## O que é medido

- visualizações, usuários e sessões;
- seleção de Campo Bom ou Portão na home;
- acesso ao site completo de cada unidade;
- cliques em WhatsApp, telefone, mapa e Instagram;
- abertura das categorias e interesse nos procedimentos;
- posição dos CTAs, origem/mídia, campanhas, UTMs e dispositivos.

`click_whatsapp` representa uma intenção de lead. O GA4 não confirma se a pessoa
enviou a mensagem, foi atendida ou comprou.

## 1. Configurar a propriedade GA4

O Measurement ID já usado pelo site é:

```text
G-3YWJG0LV81
```

No GA4, abra **Administrador > Detalhes da propriedade** e copie o **ID da
propriedade numérico**. Ele é diferente do código acima e será usado pelo painel.

Em **Administrador > Exibição de dados > Eventos**, marque `click_whatsapp` como
evento principal (conversão).

## 2. Criar dimensões personalizadas

Em **Administrador > Exibição de dados > Definições personalizadas**, crie as
dimensões abaixo. Todas têm escopo **Evento**:

| Nome exibido | Parâmetro do evento |
| --- | --- |
| Unidade | `unit` |
| Tipo de página | `page_type` |
| Posição do CTA | `cta_position` |
| Tratamento | `treatment` |
| Categoria do tratamento | `treatment_category` |

O preenchimento das dimensões pode levar de 24 a 48 horas. Eventos novos também
podem demorar para aparecer nos relatórios padrão, embora o Tempo real e o
DebugView sejam mais rápidos.

## 3. Criar acesso à Google Analytics Data API

1. Acesse o [Google Cloud Console](https://console.cloud.google.com/).
2. Crie ou selecione um projeto para a Aevin.
3. Abra **APIs e serviços > Biblioteca**, pesquise **Google Analytics Data API** e clique em **Ativar**.
4. Abra **IAM e administrador > Contas de serviço**.
5. Crie uma conta de serviço, sem precisar atribuir papel no projeto.
6. Na conta criada, abra a aba **Chaves**, clique em **Adicionar chave > Criar nova chave**, escolha **JSON** e baixe o arquivo.
7. No GA4, abra **Administrador > Gerenciamento de acesso à propriedade**.
8. Adicione o e-mail da conta de serviço como **Visualizador**.

Se o painel mostrar que a API “has not been used” ou “is disabled”, a etapa 3 ainda não foi concluída. Ative a API neste link direto do projeto:

```text
https://console.developers.google.com/apis/api/analyticsdata.googleapis.com/overview?project=619192751954
```

Aguarde 2–5 minutos e recarregue `/analytics/dashboard.php`.

O JSON é uma credencial secreta. Não envie para o Git, e-mail público ou pasta
compartilhada.

## 4. Configurar na Hostinger

Verifique se as extensões PHP `curl` e `openssl` estão habilitadas.

1. Envie a pasta `analytics/` e o arquivo `/analytics.js`.
2. Renomeie `analytics/config.example.php` para
   `analytics/config.local.php`.
3. Informe o Property ID numérico.
4. Envie a chave como `analytics/service-account.json`.
5. Gere o hash da senha pelo terminal da Hostinger:

```bash
php -r "echo password_hash('SUA-SENHA-FORTE', PASSWORD_DEFAULT), PHP_EOL;"
```

6. Cole somente o hash em `password_hash`.
7. Defina permissões `600` ou, se necessário no servidor, `640` para
   `config.local.php` e `service-account.json`.
8. Acesse `https://aevinclinic.com.br/analytics/`.

Exemplo final de configuração:

```php
<?php
return [
    'property_id' => '123456789',
    'password_hash' => '$2y$10$HASH_GERADO...',
    'service_account_file' => __DIR__ . '/service-account.json',
];
```

O `.htaccess` da pasta bloqueia acesso HTTP aos arquivos de configuração,
credenciais e código interno.

## 5. Testar o rastreamento

Use **GA4 > Relatórios > Tempo real** ou **Administrador > DebugView** e execute:

1. Abra a home e selecione Campo Bom.
2. Clique em **Site completo**.
3. Abra uma categoria de tratamento.
4. Clique em **Agendar** em um procedimento.
5. Repita pela unidade Portão.

Eventos esperados:

```text
select_city
click_full_site
view_treatments
open_treatment_category
select_treatment
click_whatsapp
click_phone
click_map
click_instagram
```

Para ativar debug temporariamente no navegador, use a extensão Google Analytics
Debugger. Não altere o código de produção para manter `debug_mode` ligado.

## 6. UTMs recomendadas

Padronize links de campanhas:

```text
https://aevinclinic.com.br/lp/campobom/?utm_source=google&utm_medium=cpc&utm_campaign=campo_bom_rejuvenescimento
https://aevinclinic.com.br/lp/portao/?utm_source=google&utm_medium=cpc&utm_campaign=portao_rejuvenescimento
```

Exemplos de `utm_source`: `google`, `instagram`, `facebook`, `whatsapp`.

Exemplos de `utm_medium`: `cpc`, `social`, `organic`, `referral`.

Use nomes consistentes, sem acentos e com `_` no lugar de espaços.

## Segurança e LGPD

- A autenticação usa sessão PHP, cookie `HttpOnly` e `SameSite=Strict`.
- Cinco erros de senha pelo mesmo IP bloqueiam novas tentativas por 15 minutos.
- O painel envia cabeçalhos contra cache e incorporação em iframe.
- Credenciais e senha não são enviadas ao navegador.
- A configuração atual carrega o GA4 diretamente, sem banner ou Consent Mode.
  Antes de ampliar mídia e coleta, faça uma revisão de LGPD e política de
  privacidade com orientação adequada.
