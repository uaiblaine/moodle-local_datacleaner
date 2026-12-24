# The text of a removed user's workshop submission stays.
my $from = q~                $DB->set_field_select('workshop_submissions', $field, $text, $goneauthor);
~;
my $to = q~~;
s/\Q$from\E/$to/s;
