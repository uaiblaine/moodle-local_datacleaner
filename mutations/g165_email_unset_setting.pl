# An unsaved divert setting deletes core's.
my $from = q~            if (!isset($config->$setting)) {
                continue;
            }
~;
my $to = q~~;
s/\Q$from\E/$to/s;
