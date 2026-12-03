# The sweep makes one pass, so a row orphaned late in the order stays.
my $from = q~        } while ($found && !$dryrun && $pass < $maxpasses);~;
my $to = q~        } while (false);~;
s/\Q$from\E/$to/s;
