# webdev-groupproject

## Group #10
- Wafi Fawwaz Sutisna, 5025251017
- Hugues Dreyfus, 5999261006
- Dzulfiqar Rafi`ussunnah, 5025251011

## Objective
Code a small library webapp that allows to manage a library collection, the loans, as well as the patrons and the staff. A JSON API interface will be developed alongside it. 

## Stack
- HTML
- CSS
- JavaScript
- PHP
- SQL

## Set-up

- Create a copy of the database using `assets/sql/db_library.sql`: just import it to your DBMS (it's written for MySQL and should work directly with PHPmyAdmin)
- [Optional] Import collection dataset to the database using `assets/sql/seed.sql`.
- Create a `.env` file: just copy and rename `.env.example` and change it to your own DBMS credentials so that you can load the db
- Create an admin from the command line using the `create_admin.php` by running: 
```
php create_admin.php admin@example.com thepasswordyouwanttouse
```
You're all set!
