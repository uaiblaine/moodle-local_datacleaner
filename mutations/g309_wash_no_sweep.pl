# The wash never sweeps after a cleaner that deletes users or courses.
my $from = q~            if ($class->needs_cascade_delete()) {
                schema_add_cascade_delete::sweep();~;
my $to = q~            if (false) {
                schema_add_cascade_delete::sweep();~;
s/\Q$from\E/$to/s;
