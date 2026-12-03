# Every LTI type setting is emptied, not only the secret rows.
my $from = q~"{$namecolumn} {$insql} AND "~;
my $to = q~"{$namecolumn} {$insql} OR "~;
s/\Q$from\E/$to/s;
