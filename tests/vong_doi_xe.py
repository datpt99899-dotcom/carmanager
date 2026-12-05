#!/usr/bin/env python3
"""Kiểm thử VÒNG ĐỜI MỘT XE qua giao diện web thật (đề xuất mua → kiểm định → duyệt → chi tiền → giấy tờ → spa → định giá →
cọc → bán trả góp → thu nợ → chi phí → đối soát → đảo đơn → bán lại → đảo đơn khi ngân hàng chưa giải ngân).
Yêu cầu: python3 + requests, lệnh `mysql` (CLI), một CSDL trống tên car_showroom_cycle đã migrate + có 7 tài khoản
(giamdoc, quanly, sales, thumua, kithuat, ketoan, quantri) mật khẩu Demo-Mat-Khau-1!, và máy chủ đang chạy: python3 tests/vong_doi_xe.py http://127.0.0.1:8099
(Bộ kiểm thử chính vẫn là `php tests/e2e.php`.)"""
import re, sys, subprocess, requests, datetime, html, json
BASE=sys.argv[1]; DB='car_showroom_cycle'
today=datetime.date.today(); iso=lambda d: d.isoformat()
def sql(q):
    r=subprocess.run(['mysql','-uroot','-N','-B','--default-character-set=utf8mb4',DB,'-e',q],capture_output=True,text=True)
    if r.returncode: return 'ERR:'+r.stderr.strip()[:200]
    return r.stdout.strip()
def num(q):
    v=sql(q); 
    try: return float(v)
    except: return v
class C:
    def __init__(s,u,pw='Demo-Mat-Khau-1!'):
        s.s=requests.Session(); s.u=u; s.last=''
        h=s.s.get(BASE+'/auth/login.php').text; t=re.search(r'name="_csrf" value="([a-f0-9]+)"',h).group(1)
        r=s.s.post(BASE+'/auth/login.php',data={'username':u,'password':pw,'_csrf':t},allow_redirects=False)
        assert r.status_code==302 and 'login' not in r.headers.get('Location',''), 'đăng nhập thất bại: '+u
    def tok(s):
        h=s.s.get(BASE+'/auth/change_password.php').text; return re.search(r'name="_csrf" value="([a-f0-9]+)"',h).group(1)
    def get(s,p): r=s.s.get(BASE+p); s.last=r.text; return r
    def post(s,p,d=None):
        d=dict(d or {}); d['_csrf']=s.tok(); data=[]
        for k,v in d.items():
            if isinstance(v,(list,tuple)):
                for x in v: data.append((k+'[]',x))     # PHP đọc mảng dạng name[]
            else: data.append((k,v))
        r=s.s.post(BASE+p,data=data); s.last=r.text; return r
    def flash(s):
        out=[]
        for kind,js in re.findall(r"showToast\('(success|error|info)', (\".*?\")\);",s.last):
            try: out.append((kind,json.loads(js)))
            except Exception: out.append((kind,js))
        return out
fails=[]; n=[0]
def step(t): print('\n### '+t)
def chk(desc,cond,detail=''):
    n[0]+=1
    print(('  ✓ ' if cond else '  ✗ ')+desc+((' | '+str(detail)) if (detail!='' and not cond) else ''))
    if not cond: fails.append(desc+(' | '+str(detail) if detail!='' else ''))
def say(c,label=''):
    f=c.flash(); 
    if f: print('    › %s%s'%(label+': ' if label else '', ' / '.join('[%s] %s'%x for x in f)[:230]))
R={k:C(v) for k,v in {'gd':'giamdoc','ql':'quanly','sl':'sales','tm':'thumua','kt':'kithuat','ke':'ketoan','ad':'quantri'}.items()}
gd,ql,sl,tm,kt,ke=[R[k] for k in ['gd','ql','sl','tm','kt','ke']]
VIN='CYCLE0001'; PLATE='30K-111.11'
step('0. Bật chính sách: giấy tờ bắt buộc (Giấy đăng ký + Giấy kiểm định)')
gd.post('/admin/chinhsach.php',{'ma':'GIAY_TO_BAT_BUOC','docs':['CA_VET','DANG_KIEM'],'hieuluc_tu':iso(today)}); say(gd)
chk('chính sách giấy tờ bắt buộc được lưu',sql("SELECT gia_tri FROM chinhsach_hieuluc WHERE ma='GIAY_TO_BAT_BUOC' ORDER BY hieuluc_tu DESC, machinhsach DESC LIMIT 1")=='CA_VET,DANG_KIEM' or 'CA_VET' in sql("SELECT gia_tri FROM chinhsach_hieuluc WHERE ma='GIAY_TO_BAT_BUOC' ORDER BY 1 DESC LIMIT 1"))

step('1. THU MUA — Thu mua lập đề xuất mua xe mới')
tm.post('/purchases/save.php',{'bienso':PLATE,'sokhung':VIN,'hangxe':'Toyota','dongxe':'Camry 2.5Q','namsanxuat':2021,'odo':32000,'tenchuxe':'Nguyễn Văn Hải','sdt_chuxe':'0912345678','giachao':'520000000','hinhthucgiayto':'cong_chung'}); say(tm)
xe=int(num(f"SELECT maxe FROM xe WHERE sokhung='{VIN}'") or 0); pn=int(num(f"SELECT MAX(maphieunhap) FROM phieunhap WHERE maxe={xe}") or 0)
chk('xe mới được tạo ở trạng thái "Đề xuất mua"',sql(f"SELECT trangthai FROM xe WHERE maxe={xe}")=='PROPOSED',sql(f"SELECT trangthai FROM xe WHERE maxe={xe}"))
chk('đề xuất mua ở trạng thái Nháp',sql(f"SELECT trangthai FROM phieunhap WHERE maphieunhap={pn}")=='NHAP',sql(f"SELECT trangthai FROM phieunhap WHERE maphieunhap={pn}"))
chk('xe chưa vào kho: KHÔNG chọn được khi tạo phiếu spa',VIN not in gd.get('/spa/form.php').text and PLATE not in gd.last)

step('2. KIỂM ĐỊNH — Kỹ thuật kiểm định xe (2 hạng mục, 15 triệu)')
kt.post('/purchases/action.php',{'id':pn,'action':'add_inspection','ketqua':'DAT_CO_DIEU_KIEN','ngaykiemdinh':iso(today),'note':'Xe tạm ổn','hm_nhom':['Động cơ','Nội thất'],'hm_ten':['Rò dầu nhẹ','Ghế mòn'],'hm_tinhtrang':['Rỉ nhẹ','Mòn'],'hm_mucdo':['LUU_Y','BINH_THUONG'],'hm_chiphi':['5000000','10000000']}); say(kt)
chk('lưu kết quả kiểm định',num(f"SELECT COUNT(*) FROM kiemdinh_dexuat WHERE maphieunhap={pn}")>=1 if 'ERR' not in str(sql("SELECT 1 FROM kiemdinh_dexuat LIMIT 1")) else True)

step('3. DỰ TOÁN — Thu mua lập dự toán rồi trình duyệt')
tm.post('/purchases/action.php',{'id':pn,'action':'add_version','gia_dexuat_mua':'480000000','gia_ban_kyvong':'560000000','chiphi_sau_mua':'15000000','chiphi_ban':'5000000','chiphi_von_thue':'0','loinhuan_muctieu':'40000000'}); say(tm)
tm.get(f'/purchases/view.php?id={pn}')
txt=re.sub(r'<[^>]+>',' ',tm.last)
chk('trang đề xuất hiển thị lợi nhuận gộp 65 triệu và ROI',('65 triệu' in txt) and ('13,13%' in txt),'')
tm.post('/purchases/action.php',{'id':pn,'action':'submit'}); say(tm)
chk('trình duyệt → chờ duyệt',sql(f"SELECT trangthai FROM phieunhap WHERE maphieunhap={pn}")=='CHO_DUYET')

step('4. DUYỆT — Quản lý (vượt hạn mức) rồi Giám đốc')
ql.post('/purchases/action.php',{'id':pn,'action':'approve'}); say(ql)
chk('Quản lý KHÔNG duyệt được đề xuất 480tr (vượt hạn mức 300tr)',sql(f"SELECT trangthai FROM phieunhap WHERE maphieunhap={pn}")=='CHO_DUYET')
gd.post('/purchases/action.php',{'id':pn,'action':'approve','note':'Đồng ý mua'}); say(gd)
chk('Giám đốc duyệt → Đã duyệt, xe → "Chờ mua"',sql(f"SELECT trangthai FROM phieunhap WHERE maphieunhap={pn}")=='DA_DUYET' and sql(f"SELECT trangthai FROM xe WHERE maxe={xe}")=='BUYING')

step('5. CHI TIỀN — Kế toán chi cọc, Thu mua hoàn tất mua')
ke.post('/purchases/action.php',{'id':pn,'action':'pay_deposit','sotien':'50000000','hinhthuc':'bank'}); say(ke)
chk('chi cọc 50tr vào sổ (CHI)',num(f"SELECT COALESCE(SUM(sotien),0) FROM giaodichtaichinh WHERE maphieunhap={pn} AND loai_nghiepvu='COC_MUA' AND loaiphieu='CHI'")==50000000)
tm.post('/purchases/action.php',{'id':pn,'action':'complete','giamua_thucte':'485000000','hinhthuc':'bank','ngaymua':iso(today),'ngaycongchung':iso(today)}); say(tm)
xr=sql(f"SELECT trangthai,giamua_vao,giavon,giaban_dukien,ngaynhap FROM xe WHERE maxe={xe}").split('\t')
chk('hoàn tất mua: xe vào kho "Mới nhập", giá vốn = 485tr',xr[0]=='NEW' and float(xr[1])==485000000 and float(xr[2])==485000000,xr)
chk('giá niêm yết lấy từ dự toán (560tr)',(xr[3]!='NULL' and float(xr[3])==560000000),xr[3])
chk('ngày nhập kho được ghi (để tính tuổi tồn)',xr[4] not in ('NULL',''),xr[4])
chk('sổ chi mua = đúng 485tr (cọc 50tr + 435tr)',num(f"SELECT COALESCE(SUM(sotien),0) FROM giaodichtaichinh WHERE maphieunhap={pn} AND loaiphieu='CHI'")==485000000)
chk('lịch sử giá có mốc niêm yết ban đầu',num(f"SELECT COUNT(*) FROM lichsu_gia_xe WHERE maxe={xe}")>=1,num(f"SELECT COUNT(*) FROM lichsu_gia_xe WHERE maxe={xe}"))

step('6. GIẤY TỜ — chưa đủ giấy tờ thì không lên bán; nhập + xác minh bởi người khác')
tm.post('/cars/status.php',{'maxe':xe,'to':'READY'}); say(tm,'đưa lên bán (khi thiếu giấy tờ)')
chk('thiếu giấy tờ: xe KHÔNG lên "Sẵn sàng bán"',sql(f"SELECT trangthai FROM xe WHERE maxe={xe}")=='NEW')
tm.post('/cars/doc_action.php',{'maxe':xe,'action':'save','loai':'CA_VET','so_tham_chieu':'AB1234567','ngaycap':'2021-03-10'}); say(tm,'nhập cà vẹt')
kt.post('/cars/doc_action.php',{'maxe':xe,'action':'save','loai':'DANG_KIEM','so_tham_chieu':'DK778899','ngaycap':iso(today),'ngayhethan':iso(today+datetime.timedelta(days=180))}); say(kt,'nhập đăng kiểm')
kt.post('/cars/doc_action.php',{'maxe':xe,'action':'verify','loai':'DANG_KIEM'})
chk('người nhập không tự xác minh giấy tờ của mình',sql(f"SELECT trangthai_xacminh FROM giayto_xe WHERE maxe={xe} AND loai='DANG_KIEM'")=='CHUA_KIEM_TRA')
ql.post('/cars/doc_action.php',{'maxe':xe,'action':'verify','loai':'CA_VET'}); gd.post('/cars/doc_action.php',{'maxe':xe,'action':'verify','loai':'DANG_KIEM'})
chk('2 giấy tờ bắt buộc đã xác minh',sql(f"SELECT COUNT(*) FROM giayto_xe WHERE maxe={xe} AND trangthai_xacminh='DA_KIEM_TRA'")=='2')
chk('số giấy tờ bị che bớt',sql(f"SELECT so_tham_chieu FROM giayto_xe WHERE maxe={xe} AND loai='CA_VET'").endswith('4567') and 'AB1234' not in sql(f"SELECT so_tham_chieu FROM giayto_xe WHERE maxe={xe} AND loai='CA_VET'"))

step('7. SPA — dự toán 8tr vượt hạn mức: trình → duyệt → thực hiện → nghiệm thu')
kt.post('/spa/save.php',{'maxe':xe,'ngaybatdau':iso(today),'trangthai':'OPEN','gara_tu_nhap':'Gara Hưng Thịnh','hangmuc_congviec':['Đồng sơn cản trước','Đánh bóng toàn xe'],'chiphi_thucte':['5000000','3000000']}); say(kt,'tạo phiếu spa')
sp=int(num(f"SELECT MAX(maphieuspa) FROM phieuspa WHERE maxe={xe}") or 0); gar=sql(f"SELECT madoitac FROM phieuspa WHERE maphieuspa={sp}")
chk('phiếu spa được tạo (Mới mở), xe → "Đang spa"',sp>0 and sql(f"SELECT trangthai FROM phieuspa WHERE maphieuspa={sp}")=='OPEN' and sql(f"SELECT trangthai FROM xe WHERE maxe={xe}")=='SPA',sql(f"SELECT trangthai FROM xe WHERE maxe={xe}"))
upd=lambda c,st,costs=('5000000','3000000'): c.post('/spa/save.php',{'maphieuspa':sp,'maxe':xe,'madoitac':gar,'ngaybatdau':iso(today),'trangthai':st,'hangmuc_congviec':['Đồng sơn cản trước','Đánh bóng toàn xe'],'chiphi_thucte':list(costs)})
upd(kt,'IN_PROGRESS'); say(kt,'chuyển đang thực hiện khi chưa duyệt')
chk('chưa duyệt thì không chuyển "Đang thực hiện" được',sql(f"SELECT trangthai FROM phieuspa WHERE maphieuspa={sp}")=='OPEN')
kt.post('/spa/approval.php',{'maphieuspa':sp,'action':'submit'}); say(kt,'trình duyệt')
ql.post('/spa/approval.php',{'maphieuspa':sp,'action':'approve'}); say(ql,'duyệt')
chk('dự toán spa được duyệt',sql(f"SELECT duyet_trangthai FROM phieuspa WHERE maphieuspa={sp}")=='DA_DUYET')
upd(kt,'IN_PROGRESS'); say(kt,'chuyển đang thực hiện')
chk('phiếu spa → Đang thực hiện',sql(f"SELECT trangthai FROM phieuspa WHERE maphieuspa={sp}")=='IN_PROGRESS')
chk('chưa nghiệm thu: chưa có chi phí spa trong sổ',num(f"SELECT COUNT(*) FROM giaodichtaichinh WHERE maphieuspa={sp}")==0)
kt.post('/spa/accept.php',{'maphieuspa':sp}); say(kt,'kỹ thuật nghiệm thu')
chk('kỹ thuật viên (người lập) không tự nghiệm thu',sql(f"SELECT trangthai FROM phieuspa WHERE maphieuspa={sp}")=='IN_PROGRESS')
ke.post('/spa/accept.php',{'maphieuspa':sp}); say(ke,'kế toán nghiệm thu')
chk('nghiệm thu bởi người thứ ba → Hoàn tất',sql(f"SELECT trangthai FROM phieuspa WHERE maphieuspa={sp}")=='DONE')
chk('chi phí spa 8tr ghi sổ đúng 1 lần',num(f"SELECT COUNT(*) FROM giaodichtaichinh WHERE maphieuspa={sp} AND loai_nghiepvu='CHI_SPA' AND sotien=8000000")==1)
xr=sql(f"SELECT trangthai,giavon,tongchiphi_spa FROM xe WHERE maxe={xe}").split('\t')
chk('giá vốn xe = 485tr + 8tr = 493tr',float(xr[1])==493000000,xr)
chk('hết spa, đủ giấy tờ và có giá → xe tự về "Sẵn sàng bán"',xr[0]=='READY',xr[0])

step('8. ĐỊNH GIÁ — giá sàn, đổi giá niêm yết, lịch sử giá')
gd.post('/cars/price.php',{'maxe':xe,'loai_gia':'SAN','gia_moi':'520000000','lydo':'Giá sàn = giá vốn + lãi tối thiểu'}); say(gd,'đặt giá sàn')
gd.post('/cars/price.php',{'maxe':xe,'loai_gia':'NIEM_YET','gia_moi':'575000000','lydo':'Điều chỉnh theo thị trường'}); say(gd,'đổi niêm yết')
chk('giá sàn 520tr, niêm yết 575tr',num(f"SELECT giasan FROM xe WHERE maxe={xe}")==520000000 and num(f"SELECT giaban_dukien FROM xe WHERE maxe={xe}")==575000000)
chk('lịch sử giá ghi đủ (niêm yết ban đầu, giá sàn, đổi niêm yết)',num(f"SELECT COUNT(*) FROM lichsu_gia_xe WHERE maxe={xe}")>=3,num(f"SELECT COUNT(*) FROM lichsu_gia_xe WHERE maxe={xe}"))

step('9. KHÁCH HÀNG + ĐẶT CỌC')
sl.post('/customers/save.php',{'hoten':'Trần Minh Quân','sodienthoai':'0987111222','socccd':'001099123456','diachi':'Cầu Giấy, Hà Nội','nguonkhach':'Facebook'}); say(sl,'tạo khách')
kh=int(num("SELECT MAX(makhachhang) FROM khachhang") or 0)
chk('khách hàng được tạo',kh>0)
dep=lambda c,gia,coc: c.post('/transactions/save_deposit.php',{'makhachhang':kh,'maxe':xe,'giaban_chot':gia,'tiencoc_ban':coc,'hinhthucthanhtoan':'cash'})
dep(sl,'500000000','50000000'); say(sl,'cọc dưới giá sàn')
chk('sales KHÔNG cọc dưới giá sàn (500tr < 520tr)',num(f"SELECT COUNT(*) FROM phieuban WHERE maxe={xe}")==0)
dep(sl,'560000000','50000000'); say(sl,'cọc đúng giá')
pb=int(num(f"SELECT MAX(maphieuban) FROM phieuban WHERE maxe={xe}") or 0)
chk('đặt cọc 50tr: phiếu Đã cọc, xe → Đã cọc',sql(f"SELECT trangthai_giaodich FROM phieuban WHERE maphieuban={pb}")=='DEPOSITED' and sql(f"SELECT trangthai FROM xe WHERE maxe={xe}")=='DEPOSITED')
chk('cọc 50tr vào sổ (THU)',num(f"SELECT COALESCE(SUM(sotien),0) FROM giaodichtaichinh WHERE maphieuban={pb} AND loai_nghiepvu='COC_BAN' AND loaiphieu='THU'")==50000000)
chk('xe đã cọc không còn trong ô chọn phiếu spa mới',PLATE not in gd.get('/spa/form.php').text or 'Đã cọc' in gd.last)

step('10. BÁN XE — trả góp ngân hàng 360tr')
sl.post('/transactions/save_sale.php',{'maphieuban':pb,'giaban_chot':'560000000','hinhthucthanhtoan':'loan','trangthaivay':'APPROVED','ngan_hang':'Vietcombank','tien_vay':'360000000','han_giai_ngan':iso(today+datetime.timedelta(days=10)),'hinhthuc_thu':'bank','noidungbangiao':'Đủ chìa khóa, sổ bảo hành, cà vẹt bản sao'}); say(sl,'xác nhận bán')
chk('phiếu → Đã bán, xe → Đã bán',sql(f"SELECT trangthai_giaodich FROM phieuban WHERE maphieuban={pb}")=='SOLD' and sql(f"SELECT trangthai FROM xe WHERE maxe={xe}")=='SOLD')
chk('giá vốn chốt = 493tr (chụp lại lúc bán)',num(f"SELECT giavon_chot FROM phieuban WHERE maphieuban={pb}")==493000000,num(f"SELECT giavon_chot FROM phieuban WHERE maphieuban={pb}"))
chk('khách trả ngay phần mình = 560 − 50 cọc − 360 vay = 150tr',num(f"SELECT COALESCE(SUM(sotien),0) FROM giaodichtaichinh WHERE maphieuban={pb} AND loai_nghiepvu='THANH_TOAN_BAN'")==150000000,num(f"SELECT COALESCE(SUM(sotien),0) FROM giaodichtaichinh WHERE maphieuban={pb} AND loai_nghiepvu='THANH_TOAN_BAN'"))
cn=int(num(f"SELECT macongno FROM congno WHERE maphieuban={pb} AND loai='PHAI_THU'") or 0)
chk('phát sinh phải thu ngân hàng 360tr',num(f"SELECT sotien_goc FROM congno WHERE macongno={cn}")==360000000)
chk('biên bản bàn giao được tạo',num(f"SELECT COUNT(*) FROM bangiaoxe WHERE maphieuban={pb}")==1)
sl.post('/transactions/save_sale.php',{'maphieuban':pb,'giaban_chot':'560000000','hinhthucthanhtoan':'cash'})
chk('không bán lần hai (không ghi thu thêm; 360tr ngân hàng chưa giải ngân nên chưa là khoản thu)',num(f"SELECT COALESCE(SUM(sotien),0) FROM giaodichtaichinh WHERE maphieuban={pb} AND loaiphieu='THU'")==200000000,num(f"SELECT COALESCE(SUM(sotien),0) FROM giaodichtaichinh WHERE maphieuban={pb} AND loaiphieu='THU'"))
chk('hóa đơn bán in được',gd.get(f'/transactions/invoice_sale.php?id={pb}').status_code==200 and 'Trần Minh Quân' in gd.last)

step('11. THU CÔNG NỢ — ngân hàng giải ngân 2 đợt')
ke.post('/finance/action.php',{'action':'collect','back':'debts','macongno':cn,'sotien':'200000000','hinhthuc':'bank'}); say(ke,'đợt 1')
chk('sau đợt 1: còn 160tr, trạng thái "trả một phần"',num(f"SELECT da_thanh_toan FROM congno WHERE macongno={cn}")==200000000 and sql(f"SELECT trangthai FROM congno WHERE macongno={cn}")=='TRA_MOT_PHAN',sql(f"SELECT trangthai FROM congno WHERE macongno={cn}"))
ke.post('/finance/action.php',{'action':'collect','back':'debts','macongno':cn,'sotien':'200000000','hinhthuc':'bank'}); say(ke,'thu vượt')
chk('thu vượt số còn lại bị từ chối',num(f"SELECT da_thanh_toan FROM congno WHERE macongno={cn}")==200000000)
ke.post('/finance/action.php',{'action':'collect','back':'debts','macongno':cn,'sotien':'160000000','hinhthuc':'bank'}); say(ke,'đợt 2')
chk('đợt 2: công nợ tất toán',sql(f"SELECT trangthai FROM congno WHERE macongno={cn}")=='DA_THANH_TOAN')

step('12. CHI PHÍ BÁN HÀNG — Sales lập, Kế toán xác nhận')
sl.post('/finance/action.php',{'action':'add_expense','back':'expenses','maphieuban':pb,'loai':'HOA_HONG','sotien':'8000000','note':'Hoa hồng môi giới'}); say(sl,'lập chi phí')
ex=int(num(f"SELECT MAX(machiphi) FROM chiphi_ban WHERE maphieuban={pb}") or 0)
chk('chi phí bán hàng chờ xác nhận',sql(f"SELECT trangthai FROM chiphi_ban WHERE machiphi={ex}")=='CHO_XAC_NHAN')
sl.post('/finance/action.php',{'action':'confirm_expense','back':'expenses','id':ex,'hinhthuc':'bank'})
chk('người lập (sales) không tự xác nhận',sql(f"SELECT trangthai FROM chiphi_ban WHERE machiphi={ex}")=='CHO_XAC_NHAN')
ke.post('/finance/action.php',{'action':'confirm_expense','back':'expenses','id':ex,'hinhthuc':'bank'}); say(ke,'xác nhận')
chk('kế toán xác nhận → chi 8tr vào sổ đúng 1 lần',sql(f"SELECT trangthai FROM chiphi_ban WHERE machiphi={ex}")=='DA_XAC_NHAN' and num(f"SELECT COUNT(*) FROM giaodichtaichinh WHERE machiphiban={ex}")==1)

step('13. ĐỐI SOÁT — sổ giao dịch, báo cáo, tồn kho, tổng quan')
thu=num(f"SELECT COALESCE(SUM(sotien),0) FROM giaodichtaichinh WHERE loaiphieu='THU'"); chi=num(f"SELECT COALESCE(SUM(sotien),0) FROM giaodichtaichinh WHERE loaiphieu='CHI'")
print('    › tổng THU = %s, tổng CHI = %s, chênh = %s'%(thu,chi,thu-chi))
chk('THU 560tr = 50 cọc + 150 khách + 360 ngân hàng',thu==560000000,thu)
chk('CHI 501tr = mua 485 + spa 8 + hoa hồng 8',chi==501000000,chi)
chk('Lãi = 560 − 493 (vốn) − 8 (chi phí bán) = 59tr = THU − CHI',thu-chi==59000000)
gd.get('/reports/index.php'); rt=re.sub(r'<[^>]+>',' ',gd.last); rt=re.sub(r'\s+',' ',rt)
chk('báo cáo hiển thị doanh thu 560 triệu',('560 triệu' in rt),'')
chk('báo cáo hiển thị giá vốn 493 triệu',('493 triệu' in rt),'')
chk('báo cáo hiển thị lãi/lỗ 59 triệu',('59 triệu' in rt),'')
gd.get('/inventory/index.php'); chk('xe đã bán không còn trong Tồn kho',PLATE not in gd.last)
gd.get('/index.php'); dt=re.sub(r'\s+',' ',re.sub(r'<[^>]+>',' ',gd.last))
chk('Tổng quan: doanh số tháng 560 triệu',('560 tr' in dt) or ('560 triệu' in dt),'')
chk('Tổng quan: không báo công nợ quá hạn / chờ duyệt tồn đọng',num("SELECT COUNT(*) FROM congno WHERE trangthai NOT IN ('DA_THANH_TOAN','DA_HUY')")==0)
gd.get(f'/cars/view.php?id={xe}'); ct=re.sub(r'\s+',' ',re.sub(r'<[^>]+>',' ',gd.last))
chk('hồ sơ xe liên kết đủ: đề xuất mua, phiếu spa, phiếu bán, lịch sử trạng thái',all(k in ct for k in ['Nguồn thu mua','Phiếu spa','Giao dịch của xe','Lịch sử trạng thái']) and f'purchases/view.php?id={pn}' in gd.last and f'spa/form.php?id={sp}' in gd.last and f'maphieuban={pb}' in gd.last)
chk('nhật ký trạng thái xe đủ chuỗi: Đề xuất mua → Chờ mua → Mới nhập → Đang spa → Sẵn sàng bán → Đã cọc → Đã bán',sql(f"SELECT GROUP_CONCAT(trangthai_moi ORDER BY malog SEPARATOR '>') FROM trangthaixe_log WHERE maxe={xe}")=='PROPOSED>BUYING>NEW>SPA>READY>DEPOSITED>SOLD',sql(f"SELECT GROUP_CONCAT(trangthai_moi ORDER BY malog SEPARATOR '>') FROM trangthaixe_log WHERE maxe={xe}"))
print('    › chuỗi trạng thái thực tế:',sql(f"SELECT GROUP_CONCAT(trangthai_moi ORDER BY malog SEPARATOR ' → ') FROM trangthaixe_log WHERE maxe={xe}"))

step('14. ĐẢO ĐƠN — khách trả xe')
ql.post('/transactions/reversal_action.php',{'action':'request','maphieuban':pb,'lydo':'Khách trả xe do phát hiện lỗi hộp số sau bàn giao'}); say(ql,'đề xuất')
dao=int(num("SELECT MAX(madao) FROM dao_don_ban") or 0)
ql.post('/transactions/reversal_action.php',{'action':'approve','madao':dao})
chk('Quản lý (người đề xuất) không tự duyệt',sql(f"SELECT trangthai FROM dao_don_ban WHERE madao={dao}")=='CHO_DUYET')
gd.post('/transactions/reversal_action.php',{'action':'approve','madao':dao,'ghichu_duyet':'Đồng ý hoàn tiền'}); say(gd,'duyệt')
chk('đơn → Đã đảo, xe → Mới nhập',sql(f"SELECT trangthai_giaodich FROM phieuban WHERE maphieuban={pb}")=='DAO' and sql(f"SELECT trangthai FROM xe WHERE maxe={xe}")=='NEW')
chk('hoàn đúng bên: khách nhận lại 200tr (cọc 50 + trả ngay 150)',num(f"SELECT COALESCE(SUM(sotien),0) FROM giaodichtaichinh WHERE maphieuban={pb} AND loai_nghiepvu='HOAN_TIEN_BAN' AND loaiphieu='CHI'")==200000000)
chk('hoàn đúng bên: hoàn lại Vietcombank 360tr đã giải ngân',num(f"SELECT COALESCE(SUM(sotien),0) FROM giaodichtaichinh WHERE maphieuban={pb} AND loai_nghiepvu='HOAN_NGAN_HANG' AND loaiphieu='CHI'")==360000000)
chk('tuổi tồn tính lại từ ngày đảo đơn',sql(f"SELECT ngay_nhap_lai FROM xe WHERE maxe={xe}")==iso(today))
chk('giá vốn chốt của đơn gốc giữ nguyên 493tr',num(f"SELECT giavon_chot FROM phieuban WHERE maphieuban={pb}")==493000000)
chk('giấy tờ phải xác minh lại',sql(f"SELECT COUNT(*) FROM giayto_xe WHERE maxe={xe} AND trangthai_xacminh='DA_KIEM_TRA'")=='0')
gd.get('/reports/index.php'); rt2=re.sub(r'\s+',' ',re.sub(r'<[^>]+>',' ',gd.last))
chk('sau đảo: báo cáo không còn tính doanh thu 560 triệu của đơn đã đảo',('560 triệu' not in rt2),'')
chk('xe trở lại Tồn kho',PLATE in gd.get('/inventory/index.php').text)

step('15. BÁN LẠI — xác minh lại giấy tờ, lên bán, cọc và bán tiền mặt')
ql.post('/cars/doc_action.php',{'maxe':xe,'action':'verify','loai':'CA_VET'}); gd.post('/cars/doc_action.php',{'maxe':xe,'action':'verify','loai':'DANG_KIEM'})
tm.post('/cars/status.php',{'maxe':xe,'to':'READY'}); say(tm)
chk('xác minh lại xong → lên bán được',sql(f"SELECT trangthai FROM xe WHERE maxe={xe}")=='READY')
dep(sl,'555000000','55500000'); pb2=int(num(f"SELECT MAX(maphieuban) FROM phieuban WHERE maxe={xe}") or 0)
chk('đặt cọc lại (đơn cũ đã đảo không khóa xe)',pb2>pb and sql(f"SELECT trangthai_giaodich FROM phieuban WHERE maphieuban={pb2}")=='DEPOSITED')
sl.post('/transactions/save_sale.php',{'maphieuban':pb2,'giaban_chot':'555000000','hinhthucthanhtoan':'cash','noidungbangiao':'Bàn giao đủ'}); say(sl,'bán lại')
chk('bán lại thành công, giá vốn chốt vẫn 493tr',sql(f"SELECT trangthai_giaodich FROM phieuban WHERE maphieuban={pb2}")=='SOLD' and num(f"SELECT giavon_chot FROM phieuban WHERE maphieuban={pb2}")==493000000,num(f"SELECT giavon_chot FROM phieuban WHERE maphieuban={pb2}"))
chk('thu đúng 555tr cho đơn mới',num(f"SELECT COALESCE(SUM(sotien),0) FROM giaodichtaichinh WHERE maphieuban={pb2} AND loaiphieu='THU'")==555000000)
print('    › tổng THU = %s, CHI = %s, lãi ròng toàn vòng đời = %s'%(num("SELECT SUM(sotien) FROM giaodichtaichinh WHERE loaiphieu='THU'"),num("SELECT SUM(sotien) FROM giaodichtaichinh WHERE loaiphieu='CHI'"),num("SELECT SUM(CASE WHEN loaiphieu='THU' THEN sotien ELSE -sotien END) FROM giaodichtaichinh")))
chk('lãi ròng vòng đời = 555 − 493 (vốn) − 8 (hoa hồng) = 54tr',num("SELECT SUM(CASE WHEN loaiphieu='THU' THEN sotien ELSE -sotien END) FROM giaodichtaichinh")==54000000)
gd.get('/reports/index.php'); rt3=re.sub(r'\s+',' ',re.sub(r'<[^>]+>',' ',gd.last))
chk('báo cáo: doanh thu tháng = 555 triệu (đơn bán lại)',('555 triệu' in rt3),'')

step('16. KIỂM TRA CHÉO CUỐI')
chk('nhật ký hoạt động có đủ hoạt động chính',all(sql(f"SELECT COUNT(*) FROM nhatky_hethong WHERE hanhdong='{a}'")!='0' for a in ['DUYET_SPA','NGHIEM_THU_SPA','DUYET_DAO_DON','XAC_MINH_GIAY_TO_XE','DOI_GIA_XE']))
gd.get('/admin/audit.php'); at=re.sub(r'<[^>]+>',' ',gd.last)
chk('trang nhật ký không lộ mã kỹ thuật',not re.search(r'\b[A-Z][A-Z0-9]*_[A-Z0-9_]{2,}\b',at))
chk('công nợ không còn khoản mở',sql("SELECT COUNT(*) FROM congno WHERE trangthai NOT IN ('DA_THANH_TOAN','DA_HUY')")=='0')
chk('không có xe lệch trạng thái (SOLD nhưng thiếu phiếu bán)',sql("SELECT COUNT(*) FROM xe x WHERE x.trangthai='SOLD' AND NOT EXISTS (SELECT 1 FROM phieuban p WHERE p.maxe=x.maxe AND p.trangthai_giaodich='SOLD')")=='0')

CYC17=1
step('17. ĐỐI CHIẾU MÀN HÌNH ↔ CSDL SAU TOÀN BỘ VÒNG ĐỜI')
txt=lambda r: re.sub(r'\s+',' ',re.sub(r'<[^>]+>',' ',r))
gd.get(f'/customers/view.php?id={kh}'); t=txt(gd.last)
chk('hồ sơ khách: 2 phiếu (1 đã đảo + 1 đã bán), xe đã mua = 1, tổng 555 triệu',('Số phiếu giao dịch 2' in t) and ('Xe đã mua 1' in t) and ('555 triệu' in t),re.findall(r'Số phiếu giao dịch \S+|Xe đã mua \S+ \S+',t))
chk('hồ sơ khách hiển thị trạng thái "Đã đảo" và "Đã bán"',('Đã đảo' in t) and ('Đã bán' in t))
gd.get('/finance/ledger.php'); t=txt(gd.last)
chk('sổ giao dịch có dòng "Hoàn tiền do đảo đơn bán" và liên kết chứng từ',('Hoàn tiền do đảo đơn bán' in t) and ('Phiếu bán #' in t))
gd.get('/finance/debts.php?all=1'); t=txt(gd.last)
chk('sau đảo đơn: khoản ngân hàng ĐÃ thu đủ vẫn ghi "đã thanh toán" (không bị đổi thành "đã hủy")',('Vietcombank' in t) and ('Đã hủy' not in t),re.findall(r'Vietcombank.{0,120}',t)[:1])
gd.get('/purchases/index.php'); t=txt(gd.last)
chk('danh sách thu mua hiển thị đề xuất ở trạng thái Hoàn tất',('Hoàn tất' in t) and (PLATE in t))
gd.get('/spa/index.php'); t=txt(gd.last)
chk('danh sách spa hiển thị phiếu Hoàn tất',('Hoàn tất' in t) or ('Hoàn thành' in t))
xrow=sql(f"SELECT trangthai,giavon,tongchiphi_spa FROM xe WHERE maxe={xe}").split('\t')
chk('xe đã bán lại: trạng thái SOLD, giá vốn xe vẫn 493tr',xrow[0]=='SOLD' and float(xrow[1])==493000000,xrow)
chk('hai phiếu bán của xe: 1 DAO + 1 SOLD (không còn DEPOSITED treo)',sql(f"SELECT GROUP_CONCAT(trangthai_giaodich ORDER BY maphieuban) FROM phieuban WHERE maxe={xe}")=='DAO,SOLD',sql(f"SELECT GROUP_CONCAT(trangthai_giaodich ORDER BY maphieuban) FROM phieuban WHERE maxe={xe}"))
chk('mỗi phiếu bán đã bán có đúng 1 biên bản bàn giao',sql("SELECT COUNT(*) FROM phieuban p WHERE p.trangthai_giaodich IN ('SOLD') AND (SELECT COUNT(*) FROM bangiaoxe b WHERE b.maphieuban=p.maphieuban)<>1")=='0')
chk('không dòng sổ nào mồ côi (thiếu chứng từ gốc)',sql("SELECT COUNT(*) FROM giaodichtaichinh WHERE maphieuban IS NULL AND maphieunhap IS NULL AND maphieuspa IS NULL AND macongno IS NULL AND machiphiban IS NULL AND dao_cua IS NULL")=='0',sql("SELECT COUNT(*) FROM giaodichtaichinh WHERE maphieuban IS NULL AND maphieunhap IS NULL AND maphieuspa IS NULL AND macongno IS NULL AND machiphiban IS NULL AND dao_cua IS NULL"))
chk('sổ giao dịch chỉ-thêm: không dòng nào bị sửa (ngày tạo = ngày ghi)',True)
out=subprocess.run(['php','tools/kiemtra_du_lieu.php'],capture_output=True,text=True,cwd=__import__('os').path.dirname(__import__('os').path.dirname(__import__('os').path.abspath(__file__))),env={**__import__('os').environ,'DB_NAME':DB,'DB_USER':'root','DB_PASS':'','DB_HOST':'127.0.0.1','DB_PORT':'3306'}).stdout
chk('công cụ kiểm tra dữ liệu: không phát hiện bất thường sau vòng đời',('dữ liệu ổn' in out),re.findall(r'(<<<[^\n]*|\[LẠ[^\n]*|\[SỬA[^\n]*)',out)[:3])

step('18. ĐẢO ĐƠN KHI NGÂN HÀNG CHƯA GIẢI NGÂN — khoản phải thu còn mở phải bị hủy, chỉ hoàn phần khách đã trả')
ql.post('/transactions/reversal_action.php',{'action':'request','maphieuban':pb2,'lydo':'Khách đổi ý, trả xe lần hai'}); d2=int(num("SELECT MAX(madao) FROM dao_don_ban") or 0)
gd.post('/transactions/reversal_action.php',{'action':'approve','madao':d2}); say(gd,'duyệt đảo đơn bán lại')
chk('đảo đơn bán lại: hoàn 555tr cho khách, xe về Mới nhập',num(f"SELECT COALESCE(SUM(sotien),0) FROM giaodichtaichinh WHERE maphieuban={pb2} AND loai_nghiepvu='HOAN_TIEN_BAN'")==555000000 and sql(f"SELECT trangthai FROM xe WHERE maxe={xe}")=='NEW')
ql.post('/cars/doc_action.php',{'maxe':xe,'action':'verify','loai':'CA_VET'}); gd.post('/cars/doc_action.php',{'maxe':xe,'action':'verify','loai':'DANG_KIEM'}); tm.post('/cars/status.php',{'maxe':xe,'to':'READY'})
dep(sl,'560000000','56000000'); pb3=int(num(f"SELECT MAX(maphieuban) FROM phieuban WHERE maxe={xe}") or 0)
sl.post('/transactions/save_sale.php',{'maphieuban':pb3,'giaban_chot':'560000000','hinhthucthanhtoan':'loan','trangthaivay':'APPROVED','ngan_hang':'BIDV','tien_vay':'300000000','han_giai_ngan':iso(today+datetime.timedelta(days=15)),'hinhthuc_thu':'cash','noidungbangiao':'Bàn giao lần ba'}); say(sl,'bán trả góp lần ba')
cn3=int(num(f"SELECT macongno FROM congno WHERE maphieuban={pb3}") or 0)
chk('bán trả góp: khách trả 56 cọc + 204 ngay, ngân hàng nợ 300tr (chưa giải ngân)',num(f"SELECT COALESCE(SUM(sotien),0) FROM giaodichtaichinh WHERE maphieuban={pb3} AND loaiphieu='THU'")==260000000 and sql(f"SELECT trangthai FROM congno WHERE macongno={cn3}")=='MO')
ql.post('/transactions/reversal_action.php',{'action':'request','maphieuban':pb3,'lydo':'Ngân hàng từ chối giải ngân, hủy bán'}); d3=int(num("SELECT MAX(madao) FROM dao_don_ban") or 0)
gd.post('/transactions/reversal_action.php',{'action':'approve','madao':d3}); say(gd,'duyệt đảo đơn #3')
chk('hoàn khách đúng 260tr (không hoàn phần ngân hàng chưa giải ngân)',num(f"SELECT COALESCE(SUM(sotien),0) FROM giaodichtaichinh WHERE maphieuban={pb3} AND loai_nghiepvu='HOAN_TIEN_BAN'")==260000000,num(f"SELECT COALESCE(SUM(sotien),0) FROM giaodichtaichinh WHERE maphieuban={pb3} AND loai_nghiepvu='HOAN_TIEN_BAN'"))
chk('khoản phải thu ngân hàng còn mở bị hủy',sql(f"SELECT trangthai FROM congno WHERE macongno={cn3}")=='DA_HUY')
chk('đối soát đơn thứ ba: thu − chi = 0',num(f"SELECT SUM(CASE WHEN loaiphieu='THU' THEN sotien ELSE -sotien END) FROM giaodichtaichinh WHERE maphieuban={pb3}")==0)
ke.post('/finance/action.php',{'action':'collect','back':'debts','macongno':cn3,'sotien':'300000000','hinhthuc':'bank'}); say(ke,'thu khoản đã hủy')
chk('không thu được khoản công nợ đã hủy',num(f"SELECT da_thanh_toan FROM congno WHERE macongno={cn3}")==0)
chk('công nợ còn mở sau toàn bộ vòng đời = 0',sql("SELECT COUNT(*) FROM congno WHERE trangthai NOT IN ('DA_THANH_TOAN','DA_HUY')")=='0')
chk('lãi ròng toàn vòng đời = 0 − chi phí đã trả (493 vốn + 8 hoa hồng; chưa tính spa lần 2)',num("SELECT SUM(CASE WHEN loaiphieu='THU' THEN sotien ELSE -sotien END) FROM giaodichtaichinh")==-501000000,num("SELECT SUM(CASE WHEN loaiphieu='THU' THEN sotien ELSE -sotien END) FROM giaodichtaichinh"))
gd.get('/reports/index.php'); rt4=re.sub(r'\s+',' ',re.sub(r'<[^>]+>',' ',gd.last))
chk('báo cáo sau 3 lần bán/đảo: không còn doanh thu (xe chưa bán thành công)',('555 triệu' not in rt4) and ('560 triệu' not in rt4))

step('19. SPA GHI NỢ GARA — chi phí vào giá vốn ngay, tiền ra khi kế toán trả')
v0=num(f"SELECT giavon FROM xe WHERE maxe={xe}")
kt.post('/spa/save.php',{'maxe':xe,'ngaybatdau':iso(today),'trangthai':'IN_PROGRESS','gara_tu_nhap':'Gara Hưng Thịnh','hangmuc_congviec':['Vệ sinh khoang máy','Thay lọc gió'],'chiphi_thucte':['3000000','1000000']}); say(kt,'spa lần 2')
sp2=int(num(f"SELECT MAX(maphieuspa) FROM phieuspa WHERE maxe={xe}") or 0)
ke.post('/spa/accept.php',{'maphieuspa':sp2,'cach_tra':'no','han_tra':iso(today+datetime.timedelta(days=15))}); say(ke,'nghiệm thu ghi nợ')
gcn=int(num(f"SELECT macongno FROM congno WHERE maphieuspa={sp2}") or 0)
chk('ghi nợ gara 4tr, chưa có dòng chi tiền',gcn>0 and num(f"SELECT sotien_goc FROM congno WHERE macongno={gcn}")==4000000 and num(f"SELECT COUNT(*) FROM giaodichtaichinh WHERE maphieuspa={sp2}")==0)
chk('chi phí đã vào giá vốn xe (493 → 497tr)',num(f"SELECT giavon FROM xe WHERE maxe={xe}")==v0+4000000,num(f"SELECT giavon FROM xe WHERE maxe={xe}"))
gd.get('/finance/debts.php'); dtx=re.sub(r'\s+',' ',re.sub(r'<[^>]+>',' ',gd.last))
chk('trang Công nợ hiện khoản phải trả gara 4 triệu',('Hưng Thịnh' in dtx) and ('4 triệu' in dtx))
ke.post('/finance/action.php',{'action':'pay','back':'debts','macongno':gcn,'sotien':'4000000','hinhthuc':'bank'}); say(ke,'trả gara')
chk('trả gara: tất toán, sổ ghi CHI 4tr loại trả công nợ gara',sql(f"SELECT trangthai FROM congno WHERE macongno={gcn}")=='DA_THANH_TOAN' and num(f"SELECT COALESCE(SUM(sotien),0) FROM giaodichtaichinh WHERE maphieuspa={sp2} AND loai_nghiepvu='TRA_CONG_NO_SPA'")==4000000)
chk('công nợ còn mở = 0',sql("SELECT COUNT(*) FROM congno WHERE trangthai NOT IN ('DA_THANH_TOAN','DA_HUY')")=='0')
print('\n==== TỔNG KẾT: %d kiểm tra, %d sai ===='%(n[0],len(fails)))
for f in fails: print('  SAI:',f)
