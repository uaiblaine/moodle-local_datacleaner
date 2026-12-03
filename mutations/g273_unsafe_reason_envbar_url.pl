# The reason for Environment bar's production URL prints the site URL with its credentials.
my $from = q~get_string('error:isenvbarproduction', 'local_datacleaner', $shown)~;
my $to = q~get_string('error:isenvbarproduction', 'local_datacleaner', $wwwroot)~;
s/\Q$from\E/$to/s;
