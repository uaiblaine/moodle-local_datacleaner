# The names in the duplicate warning are not made safe for Markdown.
my $from = q~$duplicates[] = \local_datacleaner\lib::markdown_safe((string) $name);~;
my $to = q~$duplicates[] = (string) $name;~;
s/\Q$from\E/$to/s;
