# The link text of an environment's description is only HTML-escaped.
my $from = q~'text' => \local_datacleaner\lib::markdown_safe($redacted)~;
my $to = q~'text' => s($redacted)~;
s/\Q$from\E/$to/s;
