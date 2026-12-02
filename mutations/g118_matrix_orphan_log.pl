# The orphan purge leaves no config log row.
my $from = q~        add_to_config_log(
            'matrix_orphans_purged',~;
my $to = q~        (fn() => null)(
            'matrix_orphans_purged',~;
s/\Q$from\E/$to/s;
