<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('app_cmspro_domainmanager_word_libraries')) {
            return;
        }

        Schema::create('app_cmspro_domainmanager_word_libraries', function (Blueprint $table) {
            $table->bigIncrements('id')->comment('主键ID');
            $table->string('category', 100)->comment('词库分类，如：单拼/双拼/自定义');
            $table->string('word', 100)->comment('词');
            $table->unsignedTinyInteger('status')->default(1)->comment('状态：0-禁用 1-启用');
            $table->timestamp('create_time')->nullable()->comment('创建时间');
            $table->timestamp('update_time')->nullable()->comment('更新时间');

            $table->unique(['category', 'word']);
            $table->index('category');
        });

        DB::statement("ALTER TABLE `app_cmspro_domainmanager_word_libraries` COMMENT '词库表：存储用户自定义的词库数据'");

        // 初始预置内置词库
        $this->seedDefaultWords();
    }

    public function down(): void
    {
        Schema::dropIfExists('app_cmspro_domainmanager_word_libraries');
    }

    protected function seedDefaultWords(): void
    {
        $now = now()->format('Y-m-d H:i:s');
        $words = [];

        // 单拼词库
        $singlePinyin = [
            'zhang', 'wang', 'li', 'zhao', 'chen', 'yang', 'huang', 'wu',
            'zhou', 'xu', 'sun', 'ma', 'zhu', 'hu', 'lin', 'he',
            'gao', 'luo', 'liang', 'song', 'tang', 'han', 'deng', 'feng',
            'cao', 'peng', 'zeng', 'xiao', 'tian', 'dong', 'pan', 'yuan',
            'ren', 'yu', 'yao', 'tan', 'liao', 'zou', 'xiong', 'jin',
            'su', 'wei', 'jia', 'ding', 'xie', 'yan', 'shao', 'jiang',
            'long', 'wan', 'chang', 'mao', 'ye', 'qian', 'ni', 'fang',
            'xue', 'shen', 'cheng', 'cai', 'dai', 'du',
            'fan', 'fu', 'guo', 'liu', 'lv', 'meng', 'niu', 'ou',
            'ping', 'qi', 'qin', 'ran', 'rong', 'ruan', 'shi', 'tong',
            'tu', 'wen', 'xi', 'xia', 'xian', 'xiang', 'xin',
            'xing', 'xiu', 'xuan', 'xun',
            'yi', 'yin', 'ying', 'yong', 'you',
            'yue', 'yun', 'zang', 'zhai', 'zhan', 'zhe', 'zhen',
            'zheng', 'zhi', 'zhong', 'zhuang', 'zhuo', 'zong', 'zuo',
        ];
        foreach ($singlePinyin as $word) {
            $words[] = ['category' => '单拼', 'word' => $word, 'status' => 1, 'create_time' => $now, 'update_time' => $now];
        }

        // 双拼词库
        $doublePinyin = [
            'zhongguo', 'renmin', 'jingji', 'wenhua', 'jiaoyu', 'keji', 'yule',
            'shangwu', 'gongsi', 'wangluo', 'xianshi', 'shuma', 'dianzi', 'shuji',
            'shenghuo', 'jiating', 'jiankang', 'yundong', 'tiyu', 'yinyue', 'dianying',
            'youxi', 'shejiao', 'yonghu', 'zhuce', 'denglu', 'shequ', 'luntan',
            'zixun', 'xinwen', 'meiti', 'shipin', 'guangbo', 'tushu', 'wenku',
            'baike', 'chengshi', 'ziran', 'huanjing', 'nengyuan', 'gonglu', 'qiche',
            'shangcheng', 'dianshang', 'baogao', 'fuwu', 'yewu', 'guanli', 'xitong',
            'ruanjian', 'yingyong', 'pingtai', 'shuju', 'yunying', 'cehua', 'chuangyi',
            'sheji', 'meishu', 'wenan', 'cailiao', 'ditu', 'daohang',
            'wulian', 'zhihui', 'shuzi', 'shihua', 'anfang', 'shexiang', 'shebei',
            'zhongduan', 'tongxin', 'jisuan', 'jichu', 'yuancheng', 'zaixian', 'wangxiao',
            'peixun', 'kaoshi', 'zhaosheng', 'daxue', 'xueyuan', 'yanjiu', 'lunwen',
            'qikan', 'jiangzuo', 'yansuan', 'tansuo', 'zhenliao', 'yiliao', 'yaofang',
        ];
        foreach ($doublePinyin as $word) {
            $words[] = ['category' => '双拼', 'word' => $word, 'status' => 1, 'create_time' => $now, 'update_time' => $now];
        }

        // 英文数字
        $englishDigits = [
            'one', 'two', 'three', 'four', 'five', 'six', 'seven', 'eight', 'nine', 'ten',
            'first', 'second', 'third', 'fourth', 'fifth', 'sixth', 'seventh', 'eighth', 'ninth', 'tenth',
            'top', 'best', 'good', 'great', 'nice', 'fine', 'cool', 'hot', 'new', 'old',
            'big', 'small', 'large', 'tiny', 'mini', 'max', 'super', 'mega', 'ultra', 'hyper',
            'fast', 'slow', 'high', 'low', 'easy', 'hard', 'safe', 'free', 'live', 'open',
            'home', 'work', 'life', 'love', 'care', 'help', 'fun', 'yes', 'ok', 'go',
            'web', 'net', 'app', 'pro', 'box', 'hub', 'lab', 'bay', 'cafe', 'zone',
            'cloud', 'data', 'code', 'soft', 'edge', 'core', 'node', 'link', 'wave',
            'ace', 'win', 'joy', 'sun', 'sky', 'sea', 'art', 'air', 'key', 'gift',
            'vip', 'gold', 'diy', 'mix', 'fix', 'fit', 'hit', 'bit', 'kit', 'tip',
        ];
        foreach ($englishDigits as $word) {
            $words[] = ['category' => '英文数字', 'word' => $word, 'status' => 1, 'create_time' => $now, 'update_time' => $now];
        }

        // 寓意组合
        $meaningful = [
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
        foreach ($meaningful as $word) {
            $words[] = ['category' => '寓意组合', 'word' => $word, 'status' => 1, 'create_time' => $now, 'update_time' => $now];
        }

        // 高频词汇
        $highFrequency = [
            'blog', 'shop', 'store', 'mall', 'book', 'news', 'forum',
            'wiki', 'help', 'docs', 'api', 'admin', 'mobi', 'touch',
            'music', 'video', 'photo', 'image', 'movie', 'game', 'app',
            'tool', 'note', 'info', 'page', 'group', 'team', 'club',
            'chat', 'mail', 'talk', 'bbs', 'vote', 'poll', 'live',
            'tv', 'radio', 'film', 'media', 'press', 'mag', 'feed',
            'search', 'find', 'look', 'view', 'show', 'list', 'rank',
            'best', 'top', 'pick', 'choice', 'deal', 'sale',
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
        foreach ($highFrequency as $word) {
            $words[] = ['category' => '高频词汇', 'word' => $word, 'status' => 1, 'create_time' => $now, 'update_time' => $now];
        }

        // 行业词库
        $industry = [
            'tech', 'ai', 'blockchain', 'robot', 'iot', 'saas', 'paas',
            'cloud', 'bigdata', 'analytics', 'cyber', 'digital', 'smart',
            'health', 'fitness', 'yoga', 'med', 'care', 'nurse', 'drug',
            'hospital', 'clinic', 'pharma', 'wellness', 'sport', 'gym',
            'finance', 'invest', 'stock', 'fund', 'wealth', 'money', 'capital',
            'bank', 'insure', 'credit', 'loan', 'trade', 'broker', 'exchange',
            'edu', 'learn', 'study', 'school', 'class', 'course', 'train',
            'exam', 'quiz', 'lesson', 'teach', 'read', 'write', 'test',
            'law', 'legal', 'attorney', 'court', 'judge', 'right', 'patent',
            'ip', 'copyright', 'trademark', 'comply', 'audit', 'policy',
            'design', 'art', 'draw', 'paint', 'craft', 'style', 'fashion',
            'beauty', 'model', 'photo', 'brand', 'logo', 'ui', 'ux',
        ];
        foreach ($industry as $word) {
            $words[] = ['category' => '行业词', 'word' => $word, 'status' => 1, 'create_time' => $now, 'update_time' => $now];
        }

        // 分批插入（避免一次插入过多）
        $chunks = array_chunk($words, 100);
        foreach ($chunks as $chunk) {
            DB::table('app_cmspro_domainmanager_word_libraries')->insert($chunk);
        }
    }
};
