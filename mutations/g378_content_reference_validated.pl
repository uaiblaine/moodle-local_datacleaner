# PostgreSQL validates the key of a reference, which a 0 refuses (LD2; pgsql leg only).
my $from = q~ON DELETE CASCADE NOT VALID"~;
my $to = q~ON DELETE CASCADE"~;
s/\Q$from\E/$to/s;
