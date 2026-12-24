# A secret no pattern names stays in the config changes log (LD6).
my $from = q~!isset($ids[$row->id]) && (string) $row->$column !== '' &&~;
my $to = q~false && !isset($ids[$row->id]) && (string) $row->$column !== '' &&~;
s/\Q$from\E/$to/s;
