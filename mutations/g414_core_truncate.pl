# The core cleaner truncates its tables (LD8; pgsql leg only).
my $from = q~                $DB->delete_records($table, []);~;
my $to = q~                $DB->delete_records($table);~;
s/\Q$from\E/$to/s;
