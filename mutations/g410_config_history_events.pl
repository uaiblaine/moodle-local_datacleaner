# The standard log keeps its copy of a deleted change (LD6).
my $from = q~        if (!self::$options['dryrun'] && $DB->get_manager()~;
my $to = q~        if (false && $DB->get_manager()~;
s/\Q$from\E/$to/s;
