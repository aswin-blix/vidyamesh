// Needs review by a native Hindi reader.
export default {
    common: {
        language: 'भाषा',
        retry: 'फिर से कोशिश करें',
        loading: 'लोड हो रहा है…',
        backHome: 'मुख्य पृष्ठ पर जाएँ',
    },
    status: {
        title: 'सिस्टम की स्थिति',
        intro: 'यह पृष्ठ दिखाता है कि विद्यामेश सर्वर और उससे जुड़ी सेवाएँ काम कर रही हैं या नहीं।',
        overall: {
            ok: 'सभी सेवाएँ काम कर रही हैं',
            degraded: 'कुछ सेवाएँ काम नहीं कर रही हैं',
        },
        service: 'सेवा',
        state: 'स्थिति',
        services: {
            database: 'डेटाबेस',
            redis: 'कैश और कतारें',
        },
        states: {
            ok: 'काम कर रही है',
            failed: 'काम नहीं कर रही है',
        },
        checkedAt: 'जाँच का समय: {time}',
        unreachable: 'सर्वर से संपर्क नहीं हो सका। जाँचें कि वह चल रहा है, फिर दोबारा कोशिश करें।',
    },
    notFound: {
        title: 'पृष्ठ नहीं मिला',
        text: 'पता गलत हो सकता है, या पृष्ठ हटा दिया गया हो सकता है।',
    },
};
