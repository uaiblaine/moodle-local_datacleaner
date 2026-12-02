# Reading the environments writes the rows.
my $from = q~        $records = self::filter_envbar_environments();

        $data = [];~;
my $to = q~        self::refresh_environments();
        $records = self::filter_envbar_environments();

        $data = [];~;
s/\Q$from\E/$to/s;
