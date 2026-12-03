# The MySQL sweep deletes rows whose reference is NULL.
my $from = q~            $keep = $keepnull ? " AND c.{$field} IS NOT NULL" : '';~;
my $to = q~            $keep = '';~;
s/\Q$from\E/$to/s;
