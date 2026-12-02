# Other environments are kept unless --reset.
my $from = q~        $purge = !empty(self::$options['reset']) || !get_config('cleaner_environment_matrix', 'keepotherenvironments');~;
my $to = q~        $purge = !empty(self::$options['reset']);~;
s/\Q$from\E/$to/s;
