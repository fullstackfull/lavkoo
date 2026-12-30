# What an installation is born with

Some shops of this family were born from an installation that already held these tables, and their code was written over them. An installation of another shop was not,
and the migrations of `database/migrations` alter tables that are not there. The files here make what is missing: each asks whether its table or its column exists and leaves
it alone when it does, so on a shop that has them nothing changes, and no file takes anything away.

They are run with the others, in the order of their dates (`App\Providers\MigrationServiceProvider`). They stand apart because `docs/gcc/table-ownership.json` counts these
tables as the installation's and not as this programme's, and the guards that compare the fixtures of the tests with the migrations read the programme's own folder. A new
migration belongs in `database/migrations` and not here.
