# A group of the scheduled tasks page is named after a class: its \u stops every script of the page.
my $from = q~"tasks{$key}"~;
my $to = q~$class~;
s/\Q$from\E/$to/s;
