# Listino – cenník pre WordPress

WordPress plugin s jedným cenníkom pre celý web. Ceny sa upravujú len v menu **Cenník**, na stránky sa vkladajú blokom „Cenník“ a aktualizujú sa samé.

- kategórie, podkategórie a položky (názov, popis, cena, trvanie v minútach),
- editor s ťahaním, históriou zmien a obnovou,
- export a import CSV, PDF cenníka,
- REST API `bs-cennik/v1` a akcia `bs_cennik_saved` po každom uložení.

Požiadavky: WordPress 6.5+, PHP 8.0+.

## Prepojenie s rezerváciami

Od verzie 2.3 má každá položka **trvanie** a plugin ponúka funkcie na spätný zápis (`bs_cennik_update_items`, `bs_cennik_add_item`). Využíva ich plugin [Rezervácie](https://github.com/materko/wp-rsbooking): služby, ceny a trvania sa synchronizujú oboma smermi hneď po uložení.

## Inštalácia

Obsah repozitára je priamo priečinok pluginu. Zip na nahratie cez *Pluginy → Pridať → Nahrať* musí obsahovať priečinok `bs-cennik/`:

```bash
git archive --format=zip --prefix=bs-cennik/ -o bs-cennik.zip HEAD
```
