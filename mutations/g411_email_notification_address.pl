# The notification address of the preferences gets no suffix (LD7).
my $from = q~            'user_preferences',
            'value',
            "name = 'message_processor_email_email' AND "~;
my $to = q~            'user_preferences',
            'value',
            "name = 'no_such_preference' AND "~;
s/\Q$from\E/$to/s;
