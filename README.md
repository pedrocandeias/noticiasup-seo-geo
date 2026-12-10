# Notícias U.Porto SEO + GEO

Plugin WordPress para otimização editorial de notícias, metadados de pesquisa e preparação de conteúdos para motores de resposta com IA (*Generative Engine Optimization*, GEO).

Desenvolvido por [Pedro Candeias](https://pedrocandeias.net). Inclui tradução em **português europeu (`pt_PT`)** e funciona sem serviços externos para todas as funcionalidades locais de SEO e GEO.

**Versão:** 1.6.0 · **WordPress:** 6.4+ · **PHP:** 7.4+ · **Licença:** GPL-2.0-or-later

## Funcionalidades

- **Análise editorial:** 10 verificações SEO e 12 verificações GEO, com atualização durante a edição e pontuações na lista de artigos.
- **Metadados por artigo:** título SEO, metadescrição, frase-chave principal, palavras-chave, URL canónico, indexação e seguimento de ligações.
- **Redes sociais:** imagem, título, descrição e palavras-chave independentes para Facebook, Instagram, LinkedIn, X, Threads, Bluesky, Mastodon, TikTok e YouTube.
- **Importação do Yoast:** pré-visualização, processamento em lotes, interrupção e retoma, preservação dos valores existentes e relatório dos campos a rever.
- **Dados estruturados:** Organization, WebSite, WebPage, NewsArticle/Article e BreadcrumbList em JSON-LD.
- **Descoberta de conteúdos:** índice XML próprio com endereços compatíveis com o Yoast e índice `llms.txt` opcional.
- **Resumo editorial:** campo manual «Em resumo», apresentado no artigo e incluído nos dados estruturados.
- **OpenSEO opcional:** consulta de projetos, palavras-chave e visibilidade na IA através de uma instância alojada ou própria do [OpenSEO](https://github.com/every-app/open-seo).

Compatível com o editor de blocos e com o editor clássico. As pontuações são orientações editoriais; não medem nem garantem posições nos resultados de pesquisa ou citações por sistemas de IA.

## Instalação

### A partir do código

Na pasta `wp-content/plugins` da instalação WordPress:

```bash
git clone https://github.com/pedrocandeias/noticiasup-seo-geo.git noticiasup-seo-geo
```

Ative **Notícias U.Porto SEO + GEO** na página de plugins. Abra **SEO + GEO → Definições** para configurar a entidade editora, o logótipo e o modelo de título.

### Através de um ZIP

Clone o repositório e crie um pacote instalável:

```bash
git clone https://github.com/pedrocandeias/noticiasup-seo-geo.git
cd noticiasup-seo-geo
./deploy.sh --output-dir ./dist
```

Carregue `dist/noticiasup-seo-geo-1.6.0.zip` em **Plugins → Adicionar novo → Carregar plugin**. O script requer Bash, PHP CLI, `zip` e `unzip`.

O pacote contém a pasta `noticiasup-seo-geo/` com os ficheiros necessários à instalação. Os testes, ficheiros de desenvolvimento e pacotes anteriores ficam de fora.

## Utilização

Ao editar um artigo, abra a caixa **Notícias U.Porto · SEO + GEO**:

| Separador | Configuração |
| --- | --- |
| Pesquisa | Frase-chave, título SEO, metadescrição, palavras-chave e análise |
| GEO | Resumo editorial e verificações de estrutura, fontes e clareza |
| Redes sociais | Valores comuns e dados específicos de cada rede |
| Avançadas | URL canónico, indexação, seguimento de ligações e tipo de dados estruturados |

No editor de blocos, poderá ser necessário expandir a área das metacaixas no fundo do editor. Guarde ou atualize o artigo para manter as alterações. A opção **Analisar todos os artigos**, na visão geral, atualiza as pontuações de conteúdos existentes em lotes de 20.

### Imagens e dados por rede social

A imagem é escolhida por esta ordem:

**Imagem específica da rede → imagem social comum → imagem de destaque do artigo**

Deixe os campos de imagem em branco para usar a imagem de destaque. A imagem herdada acompanha futuras alterações à imagem de destaque, sem ser copiada para os campos sociais.

Facebook controla a pré-visualização Open Graph comum da ligação. O X tem etiquetas próprias. LinkedIn e outras redes que leiam o mesmo URL recebem a pré-visualização Open Graph.

Os perfis das restantes redes, incluindo o YouTube, guardam dados editoriais que podem ser copiados com **Copiar dados de publicação**. Não publicam automaticamente nem atualizam vídeos. O plugin `noticiasup-social-poster` ainda não consome estes campos.

### Importar do Yoast

1. Abra **SEO + GEO → Importar do Yoast**.
2. Execute **Pré-visualizar importação do Yoast** e reveja o relatório.
3. Use **Importar campos em falta** para copiar os valores compatíveis.

A importação inclui títulos, descrições, frase-chave, URL canónico, opções explícitas de indexação e seguimento, Open Graph, Twitter/X e tipos de dados estruturados compatíveis. Nunca elimina dados do Yoast nem substitui campos já existentes, mesmo que estejam intencionalmente vazios. Pode interromper e retomar, incluindo depois de recarregar a página.

Não são importadas definições globais, taxonomias, redirecionamentos, categorias principais ou todas as regras avançadas do Yoast. Consulte o [guia técnico](docs/technical-guide.md) antes de mudar o plugin responsável pelos metadados públicos.

## Compatibilidade e âmbito

Quando Yoast SEO, Rank Math, All in One SEO ou The SEO Framework estão ativos, continuam responsáveis pelos metadados públicos, títulos, dados estruturados e mapas do site. A análise editorial permanece disponível. Com o Yoast, os valores sociais definidos aqui são aplicados às suas etiquetas existentes, sem criar um segundo conjunto.

O motor GEO foi adaptado do tema `noticiasupv3`, mantendo os 12 critérios e as pontuações históricas. O plugin pode funcionar sem esse tema; os critérios estão orientados para conteúdos jornalísticos em português da U.Porto.

O projeto não pretende reproduzir todas as funcionalidades do Yoast: não inclui gestão de redirecionamentos, edição de metadados de taxonomias, escrita automática com IA ou integração com o Search Console.

## Pré-visualizações em tempo real

O separador **Pesquisa** apresenta um cartão do Google com nome do site, título, descrição, data e imagem destacada. Pode alternar entre **Telemóvel** e **Computador**. O separador **Redes sociais** apresenta um cartão adaptado à rede selecionada, incluindo miniatura para YouTube e formatos de imagem para Instagram e TikTok.

As pré-visualizações atualizam-se enquanto escreve, antes de guardar. Limpar um campo repõe os valores de recurso; nas imagens, a prioridade é **rede → imagem comum → imagem destacada**. Alterar ou remover a imagem destacada também atualiza os cartões nos editores clássico e de blocos.

São simulações: o Google e as redes podem escolher outros textos ou recortes. Os perfis além de Facebook e X representam publicação manual; os campos têm de ser copiados para a rede. Uma pré-visualização não publica conteúdos nem garante indexação.

## Ajudas de preenchimento

Os campos do editor, das definições e da pesquisa OpenSEO incluem uma instrução curta e uma ligação **Saber mais**. O guia integrado explica o objetivo de cada campo, dá exemplos e descreve os valores usados quando fica em branco. Inclui a prioridade das imagens, a publicação manual por rede e as opções avançadas de indexação.

A ajuda abre num novo separador, na secção correspondente, para manter o formulário aberto. Está traduzida para português europeu e disponível a utilizadores com permissão para editar artigos, incluindo autores.

## Sitemaps XML

Sem outro plugin SEO ativo, o plugin disponibiliza automaticamente:

| Endereço | Conteúdo |
| --- | --- |
| `/sitemap_index.xml` | Índice a submeter manualmente no Google Search Console |
| `/post-sitemap.xml` | Artigos publicados e indexáveis |
| `/post-sitemap2.xml`, etc. | Páginas seguintes, até 1 000 URL por ficheiro |
| `/page-sitemap.xml` | Páginas publicadas e indexáveis |
| `/{tipo}-sitemap.xml` | Outros tipos de conteúdo públicos e acessíveis |
| `/sitemap.xml` e `/wp-sitemap.xml` | Redirecionamento permanente para o índice |

Inclui as datas de atualização dos artigos e as imagens de destaque. Exclui rascunhos, conteúdos privados, artigos protegidos por palavra-passe, artigos com `noindex`, anexos e artigos cujo URL canónico aponta para outro endereço. O `noindex` antigo do Yoast é respeitado quando não existe uma definição própria que o substitua.

O índice é anunciado no `robots.txt` virtual do WordPress. A cache é invalidada ao alterar os artigos e os metadados relevantes; não é necessário gerar ficheiros manualmente. Desativar a indexação nas definições de Leitura do WordPress também desativa os sitemaps.

**Migração do Yoast:** enquanto o Yoast estiver ativo, continua a gerir os sitemaps. Após a sua desativação, o nosso índice assume `/sitemap_index.xml`. O plugin não desativa o Yoast nem submete sitemaps ao Google. Reveja as definições globais de indexação do Yoast, que não são importadas automaticamente, e abra o índice antes de o submeter. As regras do servidor devem encaminhar os endereços XML para o WordPress; um ficheiro XML estático pode sobrepor-se ao plugin.

Em instalações sem ligações permanentes amigáveis, o endereço apresentado pelo plugin usa `?nupsg_sitemap=index`; os ficheiros por tipo usam `?nupsg_sitemap=post&nupsg_page=1`.

Esta versão inclui páginas individuais e a página inicial, mas não índices específicos de categorias, etiquetas, autores, Google News ou vídeos. Não reproduz todas as extensões de sitemap do Yoast.

## OpenSEO e privacidade

**SEO, GEO, metadados e campos sociais não precisam de uma chave de API nem de uma instância OpenSEO.**

A ligação ao OpenSEO é opcional e exige uma instância separada e credenciais. Os pedidos só são enviados por ação explícita de um administrador. O conteúdo dos artigos nunca é transmitido; podem ser enviados a chave de autenticação, o ID do projeto e a palavra-chave pesquisada. A pesquisa pode consumir créditos do serviço e exige confirmação na interface.

As chaves guardadas nas definições não são cifradas na base de dados. Em alternativa, defina `NUPSG_OPENSEO_API_KEY` na configuração do WordPress. Consulte as opções e limitações no [guia técnico](docs/technical-guide.md#openseo-connection).

## Idiomas

Inclui **Português (Portugal)**, com 366 textos traduzidos. O idioma segue as preferências do WordPress: idioma do utilizador na administração e idioma do site nas páginas públicas. As preferências existentes não são alteradas.

Os ficheiros `.pot`, `.po` e `.mo` estão em [`languages/`](languages/). Consulte as [instruções de tradução](languages/README.md) para atualizar o catálogo.

## Desenvolvimento e distribuição

```bash
# Validação de sintaxe
for file in noticiasup-seo-geo.php includes/*.php tests/*.php; do
  php -l "$file"
done
node --check assets/admin.js

# Validar e compilar a tradução, com GNU gettext
msgfmt --check --statistics \
  -o languages/noticiasup-seo-geo-pt_PT.mo \
  languages/noticiasup-seo-geo-pt_PT.po

# Criar o ZIP e a pasta descompactada correspondente
./deploy.sh --output-dir ./dist
```

Quando o plugin está instalado na estrutura WordPress, `./deploy.sh` sem argumentos escreve em `wp-content/dist`, seguindo o fluxo de distribuição NoticiasUP. O script valida a sintaxe PHP e a consistência das versões. Não envia ficheiros para produção nem altera a base de dados.

Os testes de integração estão em [`tests/`](tests/). Os testes que criam artigos devem correr numa **instalação descartável com tabelas InnoDB**; os testes de navegador também editam conteúdos de teste. Os requisitos e comandos estão no [guia técnico](docs/technical-guide.md#verification).

Para comunicar problemas ou propor melhorias, use as [issues](https://github.com/pedrocandeias/noticiasup-seo-geo/issues). Inclua a versão do WordPress, do PHP e do plugin, bem como os passos para reproduzir o problema.

## Autor e licença

**[Pedro Candeias](https://pedrocandeias.net)**

Distribuído sob a licença **GPL-2.0-or-later**. Consulte [LICENSE](LICENSE).

O conector OpenSEO é uma implementação independente; não inclui código do projeto OpenSEO. Os critérios GEO são adaptados do tema NoticiasUP, conforme descrito no guia técnico.
