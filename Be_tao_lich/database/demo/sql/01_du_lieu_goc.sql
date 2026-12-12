-- Smart Scheduling – dữ liệu demo ngày 17/12/2026
-- Tài khoản, nhân viên, vai trò, ca mẫu, ràng buộc
-- Mật khẩu mọi tài khoản: Password@123
SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;
SET UNIQUE_CHECKS = 0;

INSERT INTO `ca_maus` (`ca_mau_id`,`ten_ca`,`gio_bat_dau`,`gio_ket_thuc`,`he_so_luong`,`trang_thai`,`created_at`,`updated_at`) VALUES
(1,'Ca Sáng','06:00:00','12:00:00','1.00','ACTIVE','2026-07-15 09:00:00','2026-07-15 09:00:00'),
(2,'Ca Chiều','12:00:00','17:00:00','1.00','ACTIVE','2026-07-15 09:00:00','2026-07-15 09:00:00'),
(3,'Ca Tối','17:00:00','22:00:00','1.00','ACTIVE','2026-07-15 09:00:00','2026-07-15 09:00:00'),
(4,'Ca Đêm','22:00:00','06:00:00','1.50','PAUSED','2026-07-15 09:00:00','2026-07-15 09:00:00');

INSERT INTO `nhan_viens` (`nhan_vien_id`,`hinh_anh`,`role_tag_id`,`tai_khoan_id`,`ho_ten`,`so_dien_thoai`,`dia_chi`,`ngay_sinh`,`loai_hop_dong`,`muc_luong_gio`,`trang_thai`,`created_at`,`updated_at`) VALUES
(1,NULL,1,1,'Phạm Thu Hà','0905100037','13 Lê Duẩn, Đà Nẵng','2000-02-04','PART_TIME','40000.00','ACTIVE','2026-07-15 09:00:00','2026-07-15 09:00:00'),
(2,NULL,2,2,'Trần Minh Anh','0905100074','16 Điện Biên Phủ, Đà Nẵng','2001-03-07','PART_TIME','27000.00','ACTIVE','2026-07-15 09:00:00','2026-07-15 09:00:00'),
(3,NULL,2,3,'Lê Quốc Bảo','0905100111','19 Hùng Vương, Đà Nẵng','2002-04-10','PART_TIME','28000.00','ACTIVE','2026-07-15 09:00:00','2026-07-15 09:00:00'),
(4,NULL,2,4,'Nguyễn Hoài Chi','0905100148','22 Trần Cao Vân, Đà Nẵng','2003-05-13','PART_TIME','25000.00','ACTIVE','2026-07-15 09:00:00','2026-07-15 09:00:00'),
(5,NULL,2,5,'Võ Gia Huy','0905100185','25 Hà Huy Tập, Đà Nẵng','2004-06-16','PART_TIME','26000.00','ACTIVE','2026-07-15 09:00:00','2026-07-15 09:00:00'),
(6,NULL,2,6,'Đặng Thảo My','0905100222','28 Nguyễn Văn Linh, Đà Nẵng','2005-07-19','PART_TIME','27000.00','ACTIVE','2026-07-15 09:00:00','2026-07-15 09:00:00'),
(7,NULL,2,7,'Phan Đức Long','0905100259','31 Lê Duẩn, Đà Nẵng','1999-08-22','PART_TIME','28000.00','ACTIVE','2026-07-15 09:00:00','2026-07-15 09:00:00'),
(8,NULL,2,8,'Hồ Ngọc Lan','0905100296','34 Điện Biên Phủ, Đà Nẵng','2000-09-25','PART_TIME','25000.00','ACTIVE','2026-07-15 09:00:00','2026-07-15 09:00:00'),
(9,NULL,2,9,'Bùi Tiến Đạt','0905100333','37 Hùng Vương, Đà Nẵng','2001-10-01','PART_TIME','26000.00','ACTIVE','2026-07-15 09:00:00','2026-07-15 09:00:00'),
(10,NULL,2,10,'Ngô Khánh Vy','0905100370','40 Trần Cao Vân, Đà Nẵng','2002-11-04','PART_TIME','27000.00','ACTIVE','2026-07-15 09:00:00','2026-07-15 09:00:00'),
(11,NULL,2,11,'Trương Nhật Nam','0905100407','43 Hà Huy Tập, Đà Nẵng','2003-12-07','PART_TIME','28000.00','ACTIVE','2026-07-15 09:00:00','2026-07-15 09:00:00'),
(12,NULL,3,12,'Huỳnh Mai Phương','0905100444','46 Nguyễn Văn Linh, Đà Nẵng','2004-01-10','PART_TIME','24000.00','ACTIVE','2026-07-15 09:00:00','2026-07-15 09:00:00'),
(13,NULL,3,13,'Đỗ Thanh Tùng','0905100481','49 Lê Duẩn, Đà Nẵng','2005-02-13','PART_TIME','25000.00','ACTIVE','2026-07-15 09:00:00','2026-07-15 09:00:00'),
(14,NULL,3,14,'Lý Bích Ngọc','0905100518','52 Điện Biên Phủ, Đà Nẵng','1999-03-16','PART_TIME','26000.00','ACTIVE','2026-07-15 09:00:00','2026-07-15 09:00:00'),
(15,NULL,3,15,'Mai Anh Tuấn','0905100555','55 Hùng Vương, Đà Nẵng','2000-04-19','PART_TIME','27000.00','ACTIVE','2026-07-15 09:00:00','2026-07-15 09:00:00'),
(16,NULL,3,16,'Châu Yến Nhi','0905100592','58 Trần Cao Vân, Đà Nẵng','2001-05-22','PART_TIME','24000.00','ACTIVE','2026-07-15 09:00:00','2026-07-15 09:00:00'),
(17,NULL,3,17,'Dương Văn Khoa','0905100629','61 Hà Huy Tập, Đà Nẵng','2002-06-25','PART_TIME','25000.00','ACTIVE','2026-07-15 09:00:00','2026-07-15 09:00:00'),
(18,NULL,3,18,'Tạ Quỳnh Như','0905100666','64 Nguyễn Văn Linh, Đà Nẵng','2003-07-01','PART_TIME','26000.00','ACTIVE','2026-07-15 09:00:00','2026-07-15 09:00:00'),
(19,NULL,4,19,'Nguyễn Tấn Phát','0905100703','67 Lê Duẩn, Đà Nẵng','2004-08-04','PART_TIME','25000.00','ACTIVE','2026-07-15 09:00:00','2026-07-15 09:00:00'),
(20,NULL,4,20,'Trần Mỹ Duyên','0905100740','70 Điện Biên Phủ, Đà Nẵng','2005-09-07','PART_TIME','22000.00','ACTIVE','2026-07-15 09:00:00','2026-07-15 09:00:00'),
(21,NULL,4,21,'Lê Hoàng Sơn','0905100777','73 Hùng Vương, Đà Nẵng','1999-10-10','PART_TIME','23000.00','ACTIVE','2026-07-15 09:00:00','2026-07-15 09:00:00'),
(22,NULL,4,22,'Phạm Kiều Trinh','0905100814','76 Trần Cao Vân, Đà Nẵng','2000-11-13','PART_TIME','24000.00','ACTIVE','2026-07-15 09:00:00','2026-07-15 09:00:00'),
(23,NULL,4,23,'Vũ Đình Trọng','0905100851','79 Hà Huy Tập, Đà Nẵng','2001-12-16','PART_TIME','25000.00','ACTIVE','2026-07-15 09:00:00','2026-07-15 09:00:00'),
(24,NULL,4,24,'Đinh Hà Giang','0905100888','82 Nguyễn Văn Linh, Đà Nẵng','2002-01-19','PART_TIME','22000.00','ACTIVE','2026-07-15 09:00:00','2026-07-15 09:00:00'),
(25,NULL,4,25,'Cao Minh Trí','0905100925','85 Lê Duẩn, Đà Nẵng','2003-02-22','PART_TIME','23000.00','ACTIVE','2026-07-15 09:00:00','2026-07-15 09:00:00'),
(26,NULL,4,26,'Lâm Thu Uyên','0905100962','88 Điện Biên Phủ, Đà Nẵng','2004-03-25','PART_TIME','24000.00','ACTIVE','2026-07-15 09:00:00','2026-07-15 09:00:00'),
(27,NULL,4,27,'Tôn Bảo Khang','0905100999','91 Hùng Vương, Đà Nẵng','2005-04-01','PART_TIME','25000.00','ACTIVE','2026-07-15 09:00:00','2026-07-15 09:00:00'),
(28,NULL,4,28,'Kiều Diễm Hằng','0905101036','94 Trần Cao Vân, Đà Nẵng','1999-05-04','PART_TIME','22000.00','ACTIVE','2026-07-15 09:00:00','2026-07-15 09:00:00'),
(29,NULL,4,29,'Quách Gia Bảo','0905101073','97 Hà Huy Tập, Đà Nẵng','2000-06-07','PART_TIME','23000.00','ACTIVE','2026-07-15 09:00:00','2026-07-15 09:00:00'),
(30,NULL,4,30,'La Tường Vi','0905101110','100 Nguyễn Văn Linh, Đà Nẵng','2001-07-10','PART_TIME','24000.00','ACTIVE','2026-07-15 09:00:00','2026-07-15 09:00:00'),
(31,NULL,4,31,'Nguyễn Văn Nghỉ Việc','0905101147','103 Lê Duẩn, Đà Nẵng','2002-08-13','PART_TIME','22000.00','INACTIVE','2026-07-15 09:00:00','2026-07-15 09:00:00'),
(32,NULL,4,NULL,'Trần Chưa Cấp Tài Khoản','0905101184','106 Điện Biên Phủ, Đà Nẵng','2003-09-16','PART_TIME','22000.00','ACTIVE','2026-07-15 09:00:00','2026-07-15 09:00:00');

INSERT INTO `rang_buoc` (`id_rang_buoc`,`ma_rang_buoc`,`ten_rang_buoc`,`loai_rang_buoc`,`gia_tri`,`created_at`,`updated_at`) VALUES
(1,'GENERAL_SETTINGS','Cài đặt chung','SOFT','{\"holidays\": [{\"date\": \"2026-09-01\", \"name\": \"Nghỉ lễ Quốc khánh\", \"multiplier\": 3}, {\"date\": \"2026-09-02\", \"name\": \"Quốc khánh 2/9\", \"multiplier\": 3}, {\"date\": \"2026-12-25\", \"name\": \"Giáng sinh\", \"multiplier\": 2}, {\"date\": \"2027-01-01\", \"name\": \"Tết Dương lịch\", \"multiplier\": 3}], \"storeLat\": 16.0524777, \"storeLng\": 108.1713929, \"gracePeriodMin\": 5, \"checkInWindowMin\": 15, \"holidayMultiplier\": 1.5, \"allowedRadiusMeters\": 200, \"availabilityDeadlineDay\": \"friday\", \"availabilityDeadlineTime\": \"23:59\"}','2026-07-15 09:00:00','2026-07-15 09:00:00'),
(2,'MIN_REST_HOURS','Nghỉ tối thiểu giữa hai ca','HARD','{\"value\": 8, \"enabled\": true}','2026-07-15 09:00:00','2026-07-15 09:00:00'),
(3,'NO_NIGHT_TO_MORNING','Không xếp ca đêm liền ca sáng','HARD','{\"enabled\": true}','2026-07-15 09:00:00','2026-07-15 09:00:00'),
(4,'MAX_SHIFTS_PER_DAY','Số ca tối đa mỗi ngày','HARD','{\"value\": 1, \"enabled\": true}','2026-07-15 09:00:00','2026-07-15 09:00:00'),
(5,'MAX_HOURS_PER_DAY','Số giờ tối đa mỗi ngày','HARD','{\"value\": 8, \"enabled\": true}','2026-07-15 09:00:00','2026-07-15 09:00:00'),
(6,'MAX_HOURS_PER_WEEK','Số giờ tối đa mỗi tuần','HARD','{\"value\": 40, \"enabled\": true}','2026-07-15 09:00:00','2026-07-15 09:00:00'),
(7,'MAX_CONSECUTIVE_DAYS','Số ngày làm liên tiếp tối đa','HARD','{\"value\": 6, \"enabled\": true}','2026-07-15 09:00:00','2026-07-15 09:00:00'),
(8,'NO_SHIFT_ON_APPROVED_LEAVE','Không xếp ca vào ngày nghỉ đã duyệt','HARD','{\"enabled\": true}','2026-07-15 09:00:00','2026-07-15 09:00:00'),
(9,'MATCH_ROLE_TAG','Đúng vai trò','HARD','{\"enabled\": true}','2026-07-15 09:00:00','2026-07-15 09:00:00'),
(10,'FAIR_WORKING_HOURS','Chia đều giờ làm','SOFT','{\"enabled\": true}','2026-07-15 09:00:00','2026-07-15 09:00:00'),
(11,'BALANCE_WEEKEND_SHIFTS','Cân bằng ca cuối tuần','SOFT','{\"enabled\": true}','2026-07-15 09:00:00','2026-07-15 09:00:00'),
(12,'PREFER_STAFF_AVAILABILITY','Ưu tiên giờ rảnh đã đăng ký','SOFT','{\"enabled\": true}','2026-07-15 09:00:00','2026-07-15 09:00:00'),
(13,'NO_OVERLAP','Không trùng giờ ca','HARD','{\"enabled\": true}','2026-07-15 09:00:00','2026-07-15 09:00:00');

INSERT INTO `role_tags` (`role_tag_id`,`ten_role`,`mo_ta`,`trang_thai`,`created_at`,`updated_at`) VALUES
(1,'Quản lý',NULL,'ACTIVE','2026-07-15 09:00:00','2026-07-15 09:00:00'),
(2,'Pha chế',NULL,'ACTIVE','2026-07-15 09:00:00','2026-07-15 09:00:00'),
(3,'Thu ngân',NULL,'ACTIVE','2026-07-15 09:00:00','2026-07-15 09:00:00'),
(4,'Phục vụ',NULL,'ACTIVE','2026-07-15 09:00:00','2026-07-15 09:00:00'),
(5,'Bảo vệ',NULL,'ACTIVE','2026-07-15 09:00:00','2026-07-15 09:00:00');

INSERT INTO `tai_khoans` (`tai_khoan_id`,`email`,`mat_khau`,`vai_tro`,`trang_thai`,`must_change_password`,`created_at`,`updated_at`,`tat_email_loai`) VALUES
(1,'manager@example.com','$2y$12$mVInJnQUWEEjjdUB575UzuTch3ne8j4Z13EwOeFlEDwqnVuTCF2fO','MANAGER','ACTIVE',0,'2026-07-15 09:00:00','2026-07-15 09:00:00',NULL),
(2,'nhanvien1@example.com','$2y$12$mVInJnQUWEEjjdUB575UzuTch3ne8j4Z13EwOeFlEDwqnVuTCF2fO','STAFF','ACTIVE',0,'2026-07-15 09:00:00','2026-07-15 09:00:00',NULL),
(3,'nhanvien2@example.com','$2y$12$mVInJnQUWEEjjdUB575UzuTch3ne8j4Z13EwOeFlEDwqnVuTCF2fO','STAFF','ACTIVE',0,'2026-07-15 09:00:00','2026-07-15 09:00:00',NULL),
(4,'nhanvien3@example.com','$2y$12$mVInJnQUWEEjjdUB575UzuTch3ne8j4Z13EwOeFlEDwqnVuTCF2fO','STAFF','ACTIVE',0,'2026-07-15 09:00:00','2026-07-15 09:00:00',NULL),
(5,'nhanvien4@example.com','$2y$12$mVInJnQUWEEjjdUB575UzuTch3ne8j4Z13EwOeFlEDwqnVuTCF2fO','STAFF','ACTIVE',0,'2026-07-15 09:00:00','2026-07-15 09:00:00',NULL),
(6,'nhanvien5@example.com','$2y$12$mVInJnQUWEEjjdUB575UzuTch3ne8j4Z13EwOeFlEDwqnVuTCF2fO','STAFF','ACTIVE',0,'2026-07-15 09:00:00','2026-07-15 09:00:00',NULL),
(7,'nhanvien6@example.com','$2y$12$mVInJnQUWEEjjdUB575UzuTch3ne8j4Z13EwOeFlEDwqnVuTCF2fO','STAFF','ACTIVE',0,'2026-07-15 09:00:00','2026-07-15 09:00:00',NULL),
(8,'nhanvien7@example.com','$2y$12$mVInJnQUWEEjjdUB575UzuTch3ne8j4Z13EwOeFlEDwqnVuTCF2fO','STAFF','ACTIVE',0,'2026-07-15 09:00:00','2026-07-15 09:00:00',NULL),
(9,'nhanvien8@example.com','$2y$12$mVInJnQUWEEjjdUB575UzuTch3ne8j4Z13EwOeFlEDwqnVuTCF2fO','STAFF','ACTIVE',0,'2026-07-15 09:00:00','2026-07-15 09:00:00',NULL),
(10,'nhanvien9@example.com','$2y$12$mVInJnQUWEEjjdUB575UzuTch3ne8j4Z13EwOeFlEDwqnVuTCF2fO','STAFF','ACTIVE',0,'2026-07-15 09:00:00','2026-07-15 09:00:00',NULL),
(11,'nhanvien10@example.com','$2y$12$mVInJnQUWEEjjdUB575UzuTch3ne8j4Z13EwOeFlEDwqnVuTCF2fO','STAFF','ACTIVE',0,'2026-07-15 09:00:00','2026-07-15 09:00:00',NULL),
(12,'nhanvien11@example.com','$2y$12$mVInJnQUWEEjjdUB575UzuTch3ne8j4Z13EwOeFlEDwqnVuTCF2fO','STAFF','ACTIVE',0,'2026-07-15 09:00:00','2026-07-15 09:00:00',NULL),
(13,'nhanvien12@example.com','$2y$12$mVInJnQUWEEjjdUB575UzuTch3ne8j4Z13EwOeFlEDwqnVuTCF2fO','STAFF','ACTIVE',0,'2026-07-15 09:00:00','2026-07-15 09:00:00',NULL),
(14,'nhanvien13@example.com','$2y$12$mVInJnQUWEEjjdUB575UzuTch3ne8j4Z13EwOeFlEDwqnVuTCF2fO','STAFF','ACTIVE',0,'2026-07-15 09:00:00','2026-07-15 09:00:00',NULL),
(15,'nhanvien14@example.com','$2y$12$mVInJnQUWEEjjdUB575UzuTch3ne8j4Z13EwOeFlEDwqnVuTCF2fO','STAFF','ACTIVE',0,'2026-07-15 09:00:00','2026-07-15 09:00:00',NULL),
(16,'nhanvien15@example.com','$2y$12$mVInJnQUWEEjjdUB575UzuTch3ne8j4Z13EwOeFlEDwqnVuTCF2fO','STAFF','ACTIVE',0,'2026-07-15 09:00:00','2026-07-15 09:00:00',NULL),
(17,'nhanvien16@example.com','$2y$12$mVInJnQUWEEjjdUB575UzuTch3ne8j4Z13EwOeFlEDwqnVuTCF2fO','STAFF','ACTIVE',0,'2026-07-15 09:00:00','2026-07-15 09:00:00',NULL),
(18,'nhanvien17@example.com','$2y$12$mVInJnQUWEEjjdUB575UzuTch3ne8j4Z13EwOeFlEDwqnVuTCF2fO','STAFF','ACTIVE',0,'2026-07-15 09:00:00','2026-07-15 09:00:00',NULL),
(19,'nhanvien18@example.com','$2y$12$mVInJnQUWEEjjdUB575UzuTch3ne8j4Z13EwOeFlEDwqnVuTCF2fO','STAFF','ACTIVE',0,'2026-07-15 09:00:00','2026-07-15 09:00:00',NULL),
(20,'nhanvien19@example.com','$2y$12$mVInJnQUWEEjjdUB575UzuTch3ne8j4Z13EwOeFlEDwqnVuTCF2fO','STAFF','ACTIVE',0,'2026-07-15 09:00:00','2026-07-15 09:00:00',NULL),
(21,'nhanvien20@example.com','$2y$12$mVInJnQUWEEjjdUB575UzuTch3ne8j4Z13EwOeFlEDwqnVuTCF2fO','STAFF','ACTIVE',0,'2026-07-15 09:00:00','2026-07-15 09:00:00',NULL),
(22,'nhanvien21@example.com','$2y$12$mVInJnQUWEEjjdUB575UzuTch3ne8j4Z13EwOeFlEDwqnVuTCF2fO','STAFF','ACTIVE',0,'2026-07-15 09:00:00','2026-07-15 09:00:00',NULL),
(23,'nhanvien22@example.com','$2y$12$mVInJnQUWEEjjdUB575UzuTch3ne8j4Z13EwOeFlEDwqnVuTCF2fO','STAFF','ACTIVE',0,'2026-07-15 09:00:00','2026-07-15 09:00:00',NULL),
(24,'nhanvien23@example.com','$2y$12$mVInJnQUWEEjjdUB575UzuTch3ne8j4Z13EwOeFlEDwqnVuTCF2fO','STAFF','ACTIVE',0,'2026-07-15 09:00:00','2026-07-15 09:00:00',NULL),
(25,'nhanvien24@example.com','$2y$12$mVInJnQUWEEjjdUB575UzuTch3ne8j4Z13EwOeFlEDwqnVuTCF2fO','STAFF','ACTIVE',0,'2026-07-15 09:00:00','2026-07-15 09:00:00',NULL),
(26,'nhanvien25@example.com','$2y$12$mVInJnQUWEEjjdUB575UzuTch3ne8j4Z13EwOeFlEDwqnVuTCF2fO','STAFF','ACTIVE',0,'2026-07-15 09:00:00','2026-07-15 09:00:00',NULL),
(27,'nhanvien26@example.com','$2y$12$mVInJnQUWEEjjdUB575UzuTch3ne8j4Z13EwOeFlEDwqnVuTCF2fO','STAFF','ACTIVE',0,'2026-07-15 09:00:00','2026-07-15 09:00:00',NULL),
(28,'nhanvien27@example.com','$2y$12$mVInJnQUWEEjjdUB575UzuTch3ne8j4Z13EwOeFlEDwqnVuTCF2fO','STAFF','ACTIVE',0,'2026-07-15 09:00:00','2026-07-15 09:00:00',NULL),
(29,'nhanvien28@example.com','$2y$12$mVInJnQUWEEjjdUB575UzuTch3ne8j4Z13EwOeFlEDwqnVuTCF2fO','STAFF','ACTIVE',0,'2026-07-15 09:00:00','2026-07-15 09:00:00',NULL),
(30,'nhanvien29@example.com','$2y$12$mVInJnQUWEEjjdUB575UzuTch3ne8j4Z13EwOeFlEDwqnVuTCF2fO','STAFF','ACTIVE',0,'2026-07-15 09:00:00','2026-07-15 09:00:00',NULL),
(31,'nghiviec@example.com','$2y$12$mVInJnQUWEEjjdUB575UzuTch3ne8j4Z13EwOeFlEDwqnVuTCF2fO','STAFF','LOCKED',0,'2026-07-15 09:00:00','2026-07-15 09:00:00',NULL);


SET FOREIGN_KEY_CHECKS = 1;
SET UNIQUE_CHECKS = 1;
