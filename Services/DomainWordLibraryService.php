<?php

namespace App\Apps\CmsproDomainmanager\Services;

use App\Apps\CmsproDomainmanager\Models\WordLibrary;

/**
 * 域名定价词库服务
 * 提供常见前缀词库供管理员一键批量添加定价规则
 * 支持内置词库 + 用户自定义词库
 */
class DomainWordLibraryService
{
    /**
     * 获取内置词库
     */
    public static function getBuiltinWords(): array
    {
        return [
            '单拼' => self::singlePinyin(),
            '双拼' => self::doublePinyin(),
            '英文数字' => self::englishDigits(),
            '寓意组合' => self::meaningfulCombos(),
            '高频词汇' => self::highFrequency(),
            '行业词' => self::industryWords(),
        ];
    }

    /**
     * 单拼（常见姓氏、字）
     */
    public static function singlePinyin(): array
    {
        return [
            'zhang', 'wang', 'li', 'zhao', 'chen', 'yang', 'huang', 'wu',
            'zhou', 'xu', 'sun', 'ma', 'zhu', 'hu', 'lin', 'he',
            'gao', 'luo', 'liang', 'song', 'tang', 'han', 'deng', 'feng',
            'cao', 'peng', 'zeng', 'xiao', 'tian', 'dong', 'pan', 'yuan',
            'ren', 'yu', 'yao', 'tan', 'liao', 'zou', 'xiong', 'jin',
            'su', 'wei', 'jia', 'ding', 'xie', 'yan', 'shao', 'jiang',
            'long', 'wan', 'chang', 'mao', 'ye', 'qian', 'ni', 'fang',
            'xue', 'tang', 'shen', 'cheng', 'cao', 'cai', 'dai', 'du',
            'fan', 'fu', 'guo', 'liu', 'lv', 'meng', 'niu', 'ou',
            'ping', 'qi', 'qin', 'ran', 'rong', 'ruan', 'shi', 'tong',
            'tu', 'wang', 'wen', 'xi', 'xia', 'xian', 'xiang', 'xin',
            'xing', 'xiong', 'xiu', 'xu', 'xuan', 'xue', 'xun', 'yan',
            'yang', 'yao', 'yi', 'yin', 'ying', 'yong', 'you', 'yu',
            'yuan', 'yue', 'yun', 'zang', 'zhai', 'zhan', 'zhe', 'zhen',
            'zheng', 'zhi', 'zhong', 'zhuang', 'zhuo', 'zong', 'zou', 'zuo',
        ];
    }

    /**
     * 双拼（常见组合词）
     */
    public static function doublePinyin(): array
    {
        return [
            'zhongguo', 'renmin', 'jingji', 'wenhua', 'jiaoyu', 'keji', 'yule',
            'shangwu', 'gongsi', 'wangluo', 'xianshi', 'shuma', 'dianzi', 'shuji',
            'shenghuo', 'jiating', 'jiankang', 'yundong', 'tiyu', 'yinyue', 'dianying',
            'youxi', 'shejiao', 'yonghu', 'zhuce', 'denglu', 'shequ', 'luntan',
            'zixun', 'xinwen', 'meiti', 'shipin', 'guangbo', 'tushu', 'wenku',
            'baike', 'chengshi', 'ziran', 'huanjing', 'nengyuan', 'gonglu', 'qiche',
            'shangcheng', 'dianshang', 'baogao', 'fuwu', 'yewu', 'guanli', 'xitong',
            'ruanjian', 'yingyong', 'pingtai', 'shuju', 'yunying', 'cehua', 'chuangyi',
            'sheji', 'meishu', 'wenan', 'cailiao', 'baike', 'ditu', 'daohang',
            'wulian', 'zhihui', 'shuzi', 'shihua', 'anfang', 'shexiang', 'shebei',
            'zhongduan', 'tongxin', 'jisuan', 'jichu', 'yuancheng', 'zaixian', 'wangxiao',
            'peixun', 'kaoshi', 'zhaosheng', 'daxue', 'xueyuan', 'yanjiu', 'lunwen',
            'qikan', 'jiangzuo', 'yansuan', 'tansuo', 'zhenliao', 'yiliao', 'yaofang',
        ];
    }

    /**
     * 英文数字相关
     */
    public static function englishDigits(): array
    {
        return [
            'one', 'two', 'three', 'four', 'five', 'six', 'seven', 'eight', 'nine', 'ten',
            'first', 'second', 'third', 'fourth', 'fifth', 'sixth', 'seventh', 'eighth', 'ninth', 'tenth',
            'top', 'best', 'good', 'great', 'nice', 'fine', 'cool', 'hot', 'new', 'old',
            'big', 'small', 'large', 'tiny', 'mini', 'max', 'super', 'mega', 'ultra', 'hyper',
            'fast', 'slow', 'high', 'low', 'easy', 'hard', 'safe', 'free', 'live', 'open',
            'home', 'work', 'life', 'love', 'care', 'help', 'fun', 'yes', 'ok', 'go',
            'web', 'net', 'app', 'pro', 'box', 'hub', 'lab', 'bay', 'cafe', 'zone',
            'cloud', 'data', 'code', 'soft', 'hard', 'edge', 'core', 'node', 'link', 'wave',
            'ace', 'win', 'joy', 'sun', 'sky', 'sea', 'art', 'air', 'key', 'gift',
            'vip', 'gold', 'diy', 'mix', 'fix', 'fit', 'hit', 'bit', 'kit', 'tip',
        ];
    }

    /**
     * 有寓意组合
     */
    public static function meaningfulCombos(): array
    {
        return [
            'aijia', 'aiguo', 'aixin', 'baihe', 'baishi', 'baoxian', 'baozhang',
            'beike', 'benfu', 'bihai', 'bolan', 'boshi', 'buxi', 'caihong',
            'canghai', 'changhe', 'changqing', 'chaohua', 'chengbao', 'chengxin',
            'chunhua', 'ciwei', 'cuican', 'dadao', 'danshui', 'dengke', 'dianliang',
            'dongli', 'enqing', 'fanrong', 'feicui', 'fenfang', 'fenghuang',
            'fengjing', 'fengshou', 'fuxing', 'ganen', 'ganwu', 'gaoxin',
            'gebi', 'gongzhu', 'guanai', 'guangming', 'guihua', 'guoshu',
            'haibin', 'hailang', 'haimian', 'haoyun', 'hehua', 'heping',
            'hongye', 'huaban', 'huafei', 'huangjin', 'huanying', 'huibao',
            'huohua', 'jianshe', 'jianyi', 'jiaohui', 'jiefang', 'jihui',
            'jilei', 'jinpai', 'jingcai', 'jingying', 'jinqian', 'juece',
            'junzhu', 'kaituo', 'kangfu', 'kexue', 'kuaile', 'kuanghuan',
            'kunpeng', 'lanhai', 'lanqiu', 'lanshan', 'leiting', 'liangzi',
            'lianjie', 'lingdian', 'liushui', 'longteng', 'luguo', 'lvzhou',
            'manyou', 'meihao', 'meili', 'mengxiang', 'mianfei', 'mimeng',
            'mingcheng', 'mingyun', 'moli', 'mulin', 'nangua', 'nuanfeng',
            'nuoli', 'paihui', 'panwang', 'piaoliu', 'pindu', 'pingdan',
            'pudao', 'qianjin', 'qianli', 'qidian', 'qifen', 'qiming',
            'qinglang', 'qingnian', 'qinyao', 'quanli', 'quwei', 'remen',
            'renai', 'rengong', 'richu', 'ronghe', 'ruanmei', 'ruiyuan',
            'sanjiao', 'sanshui', 'shaonian', 'shenhua', 'shengqi', 'shibo',
            'shichang', 'shiguang', 'shiming', 'shuian', 'shunfeng', 'sijiao',
            'songshu', 'sudi', 'suibi', 'taiyang', 'tansuo', 'taoyuan',
            'tiandi', 'tianfu', 'tiankong', 'tianxia', 'tonghua', 'tuandui',
            'tufeng', 'wanan', 'wanli', 'weilai', 'wenbo', 'wencai',
            'wenhao', 'wenrou', 'wenzhi', 'wudao', 'wuli', 'xianfeng',
            'xiangcun', 'xianhua', 'xiansheng', 'xiaoyuan', 'xiehe', 'xifeng',
            'xihan', 'xinchun', 'xingfu', 'xingguang', 'xiongwei', 'xiuxian',
            'xuanlv', 'xueliang', 'xunlei', 'yangguang', 'yangqi', 'yaoyuan',
            'yibai', 'yifang', 'yijing', 'yimeng', 'yinhe', 'yinshi',
            'yishu', 'yongqi', 'youai', 'youke', 'youli', 'yuanshi',
            'yuebing', 'yueliang', 'yuhui', 'yulei', 'yunhai', 'zhaohua',
            'zhenai', 'zhengqi', 'zhiyin', 'zhongzi', 'zhoumo', 'zhuifeng',
            'ziran', 'ziyan', 'zixuan', 'zonghe', 'zuiai', 'zuihao',
        ];
    }

    /**
     * 高频通用词汇
     */
    public static function highFrequency(): array
    {
        return [
            'blog', 'shop', 'store', 'mall', 'book', 'news', 'forum',
            'wiki', 'help', 'docs', 'api', 'admin', 'mobi', 'touch',
            'music', 'video', 'photo', 'image', 'movie', 'game', 'app',
            'tool', 'note', 'info', 'page', 'group', 'team', 'club',
            'chat', 'mail', 'talk', 'bbs', 'vote', 'poll', 'live',
            'tv', 'radio', 'film', 'media', 'press', 'mag', 'feed',
            'search', 'find', 'look', 'view', 'show', 'list', 'rank',
            'best', 'top', 'rank', 'pick', 'choice', 'deal', 'sale',
            'buy', 'sell', 'pay', 'card', 'bank', 'fund', 'cash',
            'test', 'demo', 'trial', 'beta', 'alpha', 'dev', 'debug',
            'sync', 'backup', 'save', 'upload', 'download', 'share', 'link',
            'map', 'geo', 'loc', 'area', 'city', 'town', 'place',
            'job', 'hire', 'work', 'career', 'resume', 'cv', 'recruit',
            'meet', 'event', 'party', 'date', 'plan', 'trip', 'tour',
            'hotel', 'inn', 'host', 'room', 'bed', 'stay', 'travel',
            'food', 'meal', 'cook', 'eat', 'dine', 'dish', 'menu',
            'tech', 'geek', 'nerd', 'code', 'hack', 'byte', 'pixel',
            'fun', 'play', 'joy', 'smile', 'love', 'kiss', 'hug',
        ];
    }

    /**
     * 行业相关词汇
     */
    public static function industryWords(): array
    {
        return [
            // 科技
            'tech', 'ai', 'blockchain', 'robot', 'iot', 'saas', 'paas',
            'cloud', 'bigdata', 'analytics', 'cyber', 'digital', 'smart',
            // 健康
            'health', 'fitness', 'yoga', 'med', 'care', 'nurse', 'drug',
            'hospital', 'clinic', 'pharma', 'wellness', 'sport', 'gym',
            // 金融
            'finance', 'invest', 'stock', 'fund', 'wealth', 'money', 'capital',
            'bank', 'insure', 'credit', 'loan', 'trade', 'broker', 'exchange',
            // 教育
            'edu', 'learn', 'study', 'school', 'class', 'course', 'train',
            'exam', 'quiz', 'lesson', 'teach', 'read', 'write', 'test',
            // 法律
            'law', 'legal', 'attorney', 'court', 'judge', 'right', 'patent',
            'ip', 'copyright', 'trademark', 'comply', 'audit', 'policy',
            // 设计
            'design', 'art', 'draw', 'paint', 'craft', 'style', 'fashion',
            'beauty', 'model', 'photo', 'brand', 'logo', 'ui', 'ux',
        ];
    }

    /**
     * 获取所有词库分类名称列表（内置 + 用户自定义）
     */
    public static function getCategories(): array
    {
        $builtin = [
            ['id' => 'single_pinyin', 'name' => '单拼词库', 'count' => count(self::singlePinyin()), 'builtin' => true],
            ['id' => 'double_pinyin', 'name' => '双拼词库', 'count' => count(self::doublePinyin()), 'builtin' => true],
            ['id' => 'english_digits', 'name' => '英文数字', 'count' => count(self::englishDigits()), 'builtin' => true],
            ['id' => 'meaningful', 'name' => '寓意组合', 'count' => count(self::meaningfulCombos()), 'builtin' => true],
            ['id' => 'high_frequency', 'name' => '高频词汇', 'count' => count(self::highFrequency()), 'builtin' => true],
            ['id' => 'industry', 'name' => '行业词库', 'count' => count(self::industryWords()), 'builtin' => true],
        ];

        // 读取用户自定义分类
        $customCategories = WordLibrary::where('status', 1)
            ->selectRaw('category, COUNT(*) as count')
            ->groupBy('category')
            ->orderBy('category')
            ->get();

        $custom = [];
        foreach ($customCategories as $item) {
            $custom[] = [
                'id' => 'custom_' . $item->category,
                'name' => $item->category,
                'count' => (int) $item->count,
                'builtin' => false,
            ];
        }

        return array_merge($builtin, $custom);
    }

    /**
     * 根据分类名获取词列表（内置 + 自定义）
     */
    public static function getWordsByCategory(string $category): array
    {
        // 内置分类
        $method = match ($category) {
            'single_pinyin' => 'singlePinyin',
            'double_pinyin' => 'doublePinyin',
            'english_digits' => 'englishDigits',
            'meaningful' => 'meaningfulCombos',
            'high_frequency' => 'highFrequency',
            'industry' => 'industryWords',
            default => null,
        };

        if ($method && method_exists(self::class, $method)) {
            return self::$method();
        }

        // 自定义分类（custom_xxx）
        if (str_starts_with($category, 'custom_')) {
            $realCategory = substr($category, 7);
            return WordLibrary::where('category', $realCategory)
                ->where('status', 1)
                ->orderBy('id')
                ->pluck('word')
                ->toArray();
        }

        return [];
    }
}
