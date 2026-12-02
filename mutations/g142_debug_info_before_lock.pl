# run_wash() logs the context and lastwash before it holds the wash lock.
my $from = q~        // A dry run writes nothing, so it needs no lock and cannot hold one up.
~;
my $to = q~        self::debug_info();
        // A dry run writes nothing, so it needs no lock and cannot hold one up.
~;
s/\Q$from\E/$to/s;
