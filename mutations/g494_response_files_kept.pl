# The files of a removed user's attempts at questions stay.
my $from = q~            $DB->delete_records_select('files', $files);
~;
my $to = q~~;
s/\Q$from\E/$to/s;
