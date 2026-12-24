# The files of a removed user's workshop submission stay.
my $from = q~            $remove("'submission_content', 'submission_attachment'", $submissions);
~;
my $to = q~~;
s/\Q$from\E/$to/s;
