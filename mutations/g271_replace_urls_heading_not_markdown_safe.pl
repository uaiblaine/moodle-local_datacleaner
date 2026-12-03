# The production URL of the replace_urls heading is only HTML-escaped.
my $from = q~$prodwwwroot = \local_datacleaner\lib::markdown_safe(~;
my $to = q~$prodwwwroot = s(~;
s/\Q$from\E/$to/s;
