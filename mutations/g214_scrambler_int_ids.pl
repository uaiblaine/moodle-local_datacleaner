# The ids to change reach the SQL as given.
my $from = q~$this->changeonlyids = $ids === null ? null : array_values(array_unique(array_map('intval', $ids)));~;
my $to = q~$this->changeonlyids = $ids;~;
s/\Q$from\E/$to/s;
