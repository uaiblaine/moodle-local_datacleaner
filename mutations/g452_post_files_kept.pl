# The attachments of a removed user's posts stay.
my $from = q~            $DB->delete_records_select('files', "{$theirs} AND filearea IN ('post', 'attachment')");
~;
my $to = q~~;
s/\Q$from\E/$to/s;
