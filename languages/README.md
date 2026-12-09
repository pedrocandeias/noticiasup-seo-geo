# Tradução em português europeu

O catálogo `noticiasup-seo-geo-pt_PT.po` contém a tradução para Português (Portugal),
incluindo as mensagens enviadas ao JavaScript. O ficheiro `.mo` compilado acompanha
o plugin e não requer serviços externos nem plugins de tradução.

O idioma segue as definições do WordPress: o idioma do utilizador na administração
e o idioma do site nas páginas públicas. Não são alteradas as preferências do site
ou dos utilizadores. Para usar esta tradução, selecione **Português** (`pt_PT`) no
WordPress, em vez de **Português do Brasil** (`pt_BR`).

Após editar o `.po`, compile e valide com GNU gettext, a partir da pasta do plugin:

```sh
msgfmt --check --statistics \
  -o languages/noticiasup-seo-geo-pt_PT.mo \
  languages/noticiasup-seo-geo-pt_PT.po
```

O `.pot` contém os textos de origem. Ao acrescentar textos ao código, atualize-o
com `wp i18n make-pot . languages/noticiasup-seo-geo.pot --domain=noticiasup-seo-geo --exclude=tests,dist`,
depois atualize o catálogo com `msgmerge --update --backup=none languages/noticiasup-seo-geo-pt_PT.po languages/noticiasup-seo-geo.pot`.
Reveja as novas entradas e as marcadas como `fuzzy` antes de voltar a compilar.

Preserve os marcadores de formato (`%d`, `%s`, `%1$d`, etc.) e as variáveis de título
(`%%title%%`, `%%sitename%%`, etc.). A regra de plural de `pt_PT` é `n != 1`.

Os nomes de redes, identificadores técnicos e conteúdos devolvidos pelo OpenSEO
não são traduzidos. As mensagens GEO de origem já estavam em português; o catálogo
mantém-nas em português europeu, sem alterar os critérios nem as pontuações.
