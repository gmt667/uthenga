# Putting a backup back

Copies are in `~/backups/daily/YYYY-MM-DD` on the cPanel account, outside the website:

- `database.sql.gz`: every account, booking, payment and setting
- `files.tar.gz`: uploaded photos and the private settings, including the key that reads ID numbers
- `version`: the version of the code that was running

They hold private details of customers, so keep any copy you download somewhere locked.

First restore into an empty database and look at it. Only then replace the live one.

    gzip -dc database.sql.gz | mariadb --defaults-extra-file=FILE_WITH_LOGIN NAME_OF_EMPTY_DATABASE
    tar -xzf files.tar.gz -C /some/empty/folder
