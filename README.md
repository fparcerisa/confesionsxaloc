# Confessions · Col·legi Xaloc

Aplicació web per organitzar quin sacerdot va a confessar a cada missa del col·legi (diumenges i festes de precepte).

- **Pantalla inicial:** les properes misses, amb qui va a cadascuna. Les que no tenen confessor surten en taronja.
- **Cada sacerdot** entra amb el seu usuari i prem «Hi vaig» o «No hi vaig».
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
5. A *Administració → Sacerdots*, dona d’alta els altres i passa’ls l’usuari i la contrasenya.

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

## Còpies de seguretat

N’hi ha prou de desar de tant en tant el fitxer `data/confesiones.sqlite`.

## Festes de precepte

La llista és a `config.example.php` (`fiestas_fijas`). Per defecte inclou: Santa Maria, Mare de Déu (1 gen), Epifania (6 gen), Assumpció (15 ag), Tots Sants (1 nov), Immaculada (8 des) i Nadal (25 des). A Espanya l’Ascensió i el Corpus se celebren en diumenge. Convé revisar-la amb el calendari de l’Arquebisbat de Barcelona. Qualsevol missa solta es pot afegir, canviar o cancel·lar des d’*Administració*.
