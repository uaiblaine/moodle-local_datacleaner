# The notification address of a cleaned user stays (LD4).
my $from = q~'newemailattemptsleft', 'message_processor_email_email',~;
my $to = q~'newemailattemptsleft',~;
s/\Q$from\E/$to/s;
