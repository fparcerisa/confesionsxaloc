# Confessions · Col·legi Xaloc

Aplicació web per organitzar quin sacerdot va a confessar a cada missa del col·legi (diumenges i festes de precepte).

- **Pantalla inicial:** les properes misses, amb qui va a cadascuna. Les que no tenen confessor surten en taronja.
- **Cada sacerdot** entra amb el seu **enllaç personal** (sense contrasenya) i prem «Hi vaig» o «No hi vaig». El dispositiu queda recordat durant un any.
- Si un sacerdot perd l’enllaç, a «Entrar» pot demanar que l’hi enviem per correu; l’administrador també el pot copiar, reenviar o canviar-lo per un de nou (l’antic deixa de funcionar).
- **L’administrador** dona d’alta els comptes, canvia hores, afegeix misses especials, cancel·la períodes (vacances) i pot apuntar o treure qualsevol sacerdot.
- **El calendari es crea sol:** tots els diumenges i les festes de precepte dels propers mesos, a les 12:30, i la Missa del Gall (24 de desembre, 18:30).

Està feta amb **PHP + SQLite**: no cal instal·lar cap base de dades. Les dades es desen en un únic fitxer, `data/confesiones.sqlite`.

## Requisits

- PHP 8.1 o superior amb l’extensió `pdo_sqlite` (la tenen gairebé tots els allotjaments).
- Que la carpeta `data/` tingui permís d’escriptura.

## Instal·lació al servidor

1. Puja tots els fitxers a la carpeta de la web (per FTP o amb `git clone`).
2. (Opcional) Copia `config.example.php` com a `config.php` i canvia el que vulguis: hora de la missa, festes, nom…
3. Dona permís d’escriptura a la carpeta `data/` (per exemple, `chmod 775 data`).
4. Obre la web al navegador. La primera vegada et demanarà que creïs el compte de l’**administrador**.
5. A *Administració → Sacerdots*, dona d’alta els altres i envia’ls (o copia’ls) el seu enllaç d’accés.

**Apache:** els fitxers `.htaccess` ja impedeixen que es descarreguin la base de dades i el codi intern.
**Nginx:** afegeix això a la configuració del lloc:

```nginx
location ~ ^/(data|lib)/ { deny all; }
location ~ /config(\.example)?\.php$ { deny all; }
```

## Provar-la a l’ordinador

Amb PHP instal·lat, des de la carpeta del projecte:

```bash
php -S localhost:8000
```

I obre <http://localhost:8000>.

## Avisos al mòbil (notificacions)

El dia abans de cada missa, cada sacerdot apuntat rep una **notificació al mòbil**.
Cadascú l’activa a «El meu compte» → «Activar els avisos».

- **Android (Chrome):** n’hi ha prou d’obrir l’aplicació i activar-los.
- **iPhone (iOS 16.4 o posterior):** primer cal *Compartir → Afegir a la pantalla d’inici*, obrir l’aplicació des d’aquesta icona i activar-los allà.

Funciona amb *Web Push* estàndard, sense serveis externs: les claus es creen soles la primera vegada.
Cal HTTPS. Qui no tingui cap dispositiu activat rep el recordatori per correu (si n’ha posat).

## Recordatoris per correu

Cada sacerdot que hagi posat el seu correu rep un avís **el dia abans** de cada missa on està apuntat (ho pot desactivar a «El meu compte»).

1. A `config.php`, omple `url_app` i la secció `correu`:
   - `'metode' => 'mail'` fa servir el correu del servidor (funciona a la majoria d’allotjaments).
   - `'metode' => 'smtp'` envia des d’un compte de correu (Gmail amb «contrasenya d’aplicació», Office 365, el del domini…).
2. A *Administració → Sacerdots*, prem «Enviar-me un correu de prova» per comprovar-ho.
3. Programa l’enviament diari amb **cron** (per exemple a les 10:00):

   ```
   0 10 * * *  php /ruta/a/confesionsxaloc/recordatoris.php
   ```

   Si el servidor no té cron, posa una clau a `clau_cron` i fes que un servei com cron-job.org visiti cada dia `https://la-teva-web/recordatoris.php?clau=LA_CLAU`.

Cada avís s’envia una sola vegada, encara que el procés s’executi més d’un cop.

## Còpies de seguretat

N’hi ha prou de desar de tant en tant el fitxer `data/confesiones.sqlite`.

## Festes de precepte

La llista és a `config.example.php` (`fiestas_fijas`). Per defecte inclou: Santa Maria, Mare de Déu (1 gen), Epifania (6 gen), Assumpció (15 ag), Tots Sants (1 nov), Immaculada (8 des) i Nadal (25 des). A Espanya l’Ascensió i el Corpus se celebren en diumenge. Convé revisar-la amb el calendari de l’Arquebisbat de Barcelona. Qualsevol missa solta es pot afegir, canviar o cancel·lar des d’*Administració*.
