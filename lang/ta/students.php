<?php

/*
| Students: the words printed on a Tamil transfer certificate (decision 107) and registers (decision 109). Everything else
| falls back to English.
*/

return [
    'tc' => [
        'words' => [
            'gender' => ['male' => 'ஆண்', 'female' => 'பெண்', 'transgender' => 'மூன்றாம் பாலினம்'],
            'religion' => ['hindu' => 'இந்து', 'muslim' => 'முஸ்லிம்', 'christian' => 'கிறிஸ்தவர்', 'sikh' => 'சீக்கியர்', 'buddhist' => 'பௌத்தர்', 'jain' => 'சமணர்', 'parsi' => 'பார்சி', 'other' => 'பிற'],
            'category' => ['general' => 'பொது', 'obc' => 'இதர பிற்படுத்தப்பட்ட வகுப்பு (OBC)', 'sc' => 'பட்டியல் சாதி (SC)', 'st' => 'பட்டியல் பழங்குடி (ST)', 'ews' => 'பொருளாதாரத்தில் நலிந்த பிரிவு (EWS)'],
            'promotion' => ['yes' => 'ஆம்', 'no' => 'இல்லை', 'results_awaited' => 'தேர்வு முடிவு வரவேண்டும்'],
            'medium' => ['en' => 'ஆங்கிலம்', 'ta' => 'தமிழ்', 'hi' => 'இந்தி', 'te' => 'தெலுங்கு', 'kn' => 'கன்னடம்', 'ml' => 'மலையாளம்', 'mr' => 'மராத்தி', 'bn' => 'வங்காளம்', 'gu' => 'குஜராத்தி', 'pa' => 'பஞ்சாபி', 'or' => 'ஒடியா', 'ur' => 'உருது'],
        ],
    ],
    // Decision 109: the words printed on a Tamil register.
    'registers' => [
        'words' => [
            'standing' => ['active' => 'பயின்று வருகிறார்', 'withdrawn' => 'விலகினார்', 'struck_off' => 'பெயர் நீக்கப்பட்டது', 'transferred' => 'மாற்றுச் சான்றிதழுடன் விலகினார்', 'alumni' => 'படிப்பை முடித்தார்', 'cancelled' => 'சேர்க்கை ரத்து'],
            'steps' => [
                'withdrawn' => 'விலகினார்', 'struck_off' => 'பெயர் நீக்கப்பட்டது', 'transferred' => 'மாற்றுச் சான்றிதழுடன் விலகினார்', 'tc_after_leaving' => 'விலகிய பின் மாற்றுச் சான்றிதழ் வழங்கப்பட்டது',
                'readmitted' => 'மீண்டும் சேர்க்கப்பட்டார்', 'passed_out' => 'படிப்பை முடித்தார்', 'passing_out_undone' => 'படிப்பு முடிவு திரும்பப் பெறப்பட்டது',
            ],
            'fields' => [
                'admission_no' => 'சேர்க்கை எண்', 'admission_date' => 'சேர்க்கை நாள்', 'admitted_class_id' => 'சேர்க்கப்பட்ட வகுப்பு', 'full_name' => 'பெயர்',
                'name_local' => 'பிராந்திய எழுத்தில் பெயர்', 'date_of_birth' => 'பிறந்த தேதி', 'gender' => 'பாலினம்', 'religion' => 'சமயம்', 'category' => 'வகுப்புப் பிரிவு',
                'community' => 'சாதி', 'mother_tongue' => 'தாய்மொழி', 'nationality' => 'நாட்டினம்', 'previous_school' => 'முந்தைய பள்ளி',
            ],
            'tc_status' => ['issued' => 'வழங்கப்பட்டது', 'cancelled' => 'ரத்து செய்யப்பட்டது'],
        ],
    ],
];
