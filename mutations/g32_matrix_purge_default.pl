# Other environments are kept unless --reset.
my $from = q~        $purge = !\\local_datacleaner\\clean::keeps_other_environments();~;
my $to = q~        $purge = !empty(self::$options['reset']);~;
s/\Q$from\E/$to/s;
