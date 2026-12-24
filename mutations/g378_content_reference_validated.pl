# PostgreSQL validates the key of a content reference, which a 0 refuses (LD2; pgsql leg only).
my $from = q~$content ? ' NOT VALID' : ''~;
my $to = q~''~;
s/\Q$from\E/$to/s;
