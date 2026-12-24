# The database object keeps the loader of the deleted cache configuration (LD11).
my $from = q~        (new \ReflectionProperty(\moodle_database::class, 'metacache'))->setValue($DB, null);~;
my $to = q~~;
s/\Q$from\E/$to/s;
