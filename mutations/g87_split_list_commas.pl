# A comma-separated setting is split on lines only.
my $from = q~$commas ? '/(?:,|\R)/' : '/\R/'~;
my $to = q~'/\R/'~;
s/\Q$from\E/$to/s;
