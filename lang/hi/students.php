<?php

/*
| Students: the words printed on a Hindi transfer certificate (decision 107) and registers (decision 109). Everything else
| falls back to English.
*/

return [
    'tc' => [
        'words' => [
            'gender' => ['male' => 'पुरुष', 'female' => 'महिला', 'transgender' => 'ट्रांसजेंडर'],
            'religion' => ['hindu' => 'हिंदू', 'muslim' => 'मुस्लिम', 'christian' => 'ईसाई', 'sikh' => 'सिख', 'buddhist' => 'बौद्ध', 'jain' => 'जैन', 'parsi' => 'पारसी', 'other' => 'अन्य'],
            'category' => ['general' => 'सामान्य', 'obc' => 'अन्य पिछड़ा वर्ग (OBC)', 'sc' => 'अनुसूचित जाति (SC)', 'st' => 'अनुसूचित जनजाति (ST)', 'ews' => 'आर्थिक रूप से कमज़ोर वर्ग (EWS)'],
            'promotion' => ['yes' => 'हाँ', 'no' => 'नहीं', 'results_awaited' => 'परिणाम आना शेष'],
            'medium' => ['en' => 'अंग्रेज़ी', 'ta' => 'तमिल', 'hi' => 'हिंदी', 'te' => 'तेलुगु', 'kn' => 'कन्नड़', 'ml' => 'मलयालम', 'mr' => 'मराठी', 'bn' => 'बांग्ला', 'gu' => 'गुजराती', 'pa' => 'पंजाबी', 'or' => 'ओड़िया', 'ur' => 'उर्दू'],
        ],
    ],
    // Decision 109: the words printed on a Hindi register.
    'registers' => [
        'words' => [
            'standing' => ['active' => 'अध्ययनरत', 'withdrawn' => 'नाम वापस लिया गया', 'struck_off' => 'नाम काटा गया', 'transferred' => 'स्थानांतरण प्रमाण-पत्र के साथ गया', 'alumni' => 'उत्तीर्ण होकर गया', 'cancelled' => 'प्रवेश रद्द'],
            'steps' => [
                'withdrawn' => 'नाम वापस लिया गया', 'struck_off' => 'नाम काटा गया', 'transferred' => 'स्थानांतरण प्रमाण-पत्र के साथ गया', 'tc_after_leaving' => 'जाने के बाद स्थानांतरण प्रमाण-पत्र जारी',
                'readmitted' => 'पुनः प्रवेश', 'passed_out' => 'उत्तीर्ण होकर गया', 'passing_out_undone' => 'उत्तीर्ण होकर जाना वापस लिया गया',
            ],
            'fields' => [
                'admission_no' => 'प्रवेश संख्या', 'admission_date' => 'प्रवेश तिथि', 'admitted_class_id' => 'प्रवेश की कक्षा', 'full_name' => 'नाम',
                'name_local' => 'क्षेत्रीय लिपि में नाम', 'date_of_birth' => 'जन्म तिथि', 'gender' => 'लिंग', 'religion' => 'धर्म', 'category' => 'वर्ग',
                'community' => 'जाति', 'mother_tongue' => 'मातृभाषा', 'nationality' => 'राष्ट्रीयता', 'previous_school' => 'पिछला विद्यालय',
            ],
            'tc_status' => ['issued' => 'जारी', 'cancelled' => 'रद्द'],
        ],
    ],
];
