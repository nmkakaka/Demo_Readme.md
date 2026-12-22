<?php

namespace Database\Seeders;

use App\Models\Book;
use App\Models\BookCover;
use App\Models\StockMovement;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Http;
use Throwable;

class BookSeeder extends Seeder
{
    public function run(): void
    {
        foreach ($this->books() as $bookData) {
            $imagePath = $this->resolveBookCoverImage(
                $bookData['slug'],
                $bookData['title'],
                $bookData['author'],
                $bookData['category_id'],
                $bookData['publisher'],
            );

            $book = Book::firstOrCreate(
                ['id' => $bookData['id']],
                [
                    'category_id' => $bookData['category_id'],
                    'title' => $bookData['title'],
                    'slug' => $bookData['slug'],
                    'author' => $bookData['author'],
                    'publisher' => $bookData['publisher'],
                    'isbn' => $bookData['isbn'],
                    'publish_year' => $bookData['publish_year'],
                    'pages' => $bookData['pages'],
                    'price' => $bookData['price'],
                    'stock' => $bookData['stock'],
                    'description' => $bookData['description'],
                    'image' => $imagePath,
                    'cover_type' => $bookData['cover_type'],
                    'is_active' => $bookData['is_active'],
                ],
            );

            $primaryCover = BookCover::firstOrCreate(
                [
                    'book_id' => $book->id,
                    'cover_type' => $bookData['cover_type'],
                ],
                [
                    'price' => $bookData['price'],
                    'stock' => $bookData['stock'],
                ],
            );

            $this->ensureInitialStockMovement($book->id, $primaryCover);

            foreach ($bookData['extra_covers'] as $extraCover) {
                $cover = BookCover::firstOrCreate(
                    [
                        'book_id' => $book->id,
                        'cover_type' => $extraCover['cover_type'],
                    ],
                    [
                        'price' => $extraCover['price'],
                        'stock' => $extraCover['stock'],
                    ],
                );

                $this->ensureInitialStockMovement($book->id, $cover);
            }
        }
    }

    private function ensureInitialStockMovement(int $bookId, BookCover $cover): void
    {
        if ($bookId <= 4 || $cover->stock <= 0) {
            return;
        }

        if (StockMovement::query()->where('book_cover_id', $cover->id)->exists()) {
            return;
        }

        StockMovement::query()->create([
            'book_id' => $bookId,
            'book_cover_id' => $cover->id,
            'type' => 'import',
            'quantity_change' => $cover->stock,
            'note' => 'Khởi tạo tồn kho mẫu',
        ]);
    }

    /**
     * @return list<array{
     *     id: int,
     *     category_id: int,
     *     title: string,
     *     slug: string,
     *     author: string,
     *     publisher: string,
     *     isbn: string,
     *     publish_year: int,
     *     pages: int,
     *     price: int,
     *     stock: int,
     *     description: string,
     *     cover_type: 'paperback'|'hardcover',
     *     is_active: bool,
     *     extra_covers: list<array{
     *         cover_type: 'paperback'|'hardcover',
     *         price: int,
     *         stock: int,
     *     }>,
     * }>
     */
    private function books(): array
    {
        return [
            // Danh mục: Nuôi dạy con
            [
                'id' => 1,
                'category_id' => 5,
                'title' => 'Kỷ Luật Không Nước Mắt',
                'slug' => 'ky-luat-khong-nuoc-mat',
                'author' => 'Trần Thị Ái Liên',
                'publisher' => 'NXB Phụ Nữ Việt Nam',
                'isbn' => '9786045678901',
                'publish_year' => 2020,
                'pages' => 232,
                'price' => 89000,
                'stock' => 48,
                'description' => 'Phương pháp giáo dục giúp cha mẹ thiết lập giới hạn và uốn nắn hành vi của trẻ bằng sự tôn trọng thay vì đòn roi.',
                'cover_type' => 'paperback',
                'is_active' => true,
                'extra_covers' => [
                    ['cover_type' => 'hardcover', 'price' => 139000, 'stock' => 15],
                ],
            ],
            [
                'id' => 2,
                'category_id' => 5,
                'title' => 'Chờ Đến Mẫu Giáo Thì Đã Muộn',
                'slug' => 'cho-den-mau-giao-thi-da-muon',
                'author' => 'Ibuka Masaru',
                'publisher' => 'NXB Lao Động',
                'isbn' => '9786049812345',
                'publish_year' => 2021,
                'pages' => 256,
                'price' => 76000,
                'stock' => 30,
                'description' => 'Nghiên cứu kinh điển của nhà sáng lập Sony về tầm quan trọng của việc khơi mở tiềm năng não bộ trẻ từ 0 đến 3 tuổi.',
                'cover_type' => 'paperback',
                'is_active' => true,
                'extra_covers' => [
                    ['cover_type' => 'hardcover', 'price' => 125000, 'stock' => 18],
                ],
            ],

            // Danh mục: Tâm lý - Kỹ năng sống
            [
                'id' => 3,
                'category_id' => 2,
                'title' => 'Đắc Nhân Tâm',
                'slug' => 'dac-nhan-tam',
                'author' => 'Dale Carnegie',
                'publisher' => 'NXB Tổng Hợp TP.HCM',
                'isbn' => '9786045889012',
                'publish_year' => 2021,
                'pages' => 320,
                'price' => 86000,
                'stock' => 99,
                'description' => 'Nghệ thuật giao tiếp, thu phục lòng người và xây dựng mối quan hệ bền vững trong công việc và cuộc sống.',
                'cover_type' => 'paperback',
                'is_active' => true,
                'extra_covers' => [
                    ['cover_type' => 'hardcover', 'price' => 145000, 'stock' => 25],
                ],
            ],

            // Danh mục: Văn học
            [
                'id' => 4,
                'category_id' => 1,
                'title' => 'Nhà Giả Kim',
                'slug' => 'nha-gia-kim',
                'author' => 'Paulo Coelho',
                'publisher' => 'NXB Hội Nhà Văn',
                'isbn' => '9786043060249',
                'publish_year' => 2020,
                'pages' => 228,
                'price' => 79000,
                'stock' => 15,
                'description' => 'Hành trình đi tìm kho báu và vận mệnh của cậu bé chăn cừu Santiago từ Tây Ban Nha qua sa mạc tới Ai Cập.',
                'cover_type' => 'paperback',
                'is_active' => true,
                'extra_covers' => [
                    ['cover_type' => 'hardcover', 'price' => 135000, 'stock' => 15],
                ],
            ],

            // Danh mục: Nuôi dạy con
            [
                'id' => 5,
                'category_id' => 5,
                'title' => 'Vô Cùng Tàn Nhẫn Vô Cùng Yêu Thương',
                'slug' => 'vo-cung-tan-nhan-vo-cung-yeu-thuong',
                'author' => 'Sara Imas',
                'publisher' => 'NXB Dân Trí',
                'isbn' => '9786043319876',
                'publish_year' => 2020,
                'pages' => 416,
                'price' => 135000,
                'stock' => 40,
                'description' => 'Câu chuyện nuôi dạy con tự lập và bản lĩnh của một người mẹ Do Thái sinh ra và lớn lên tại Thượng Hải.',
                'cover_type' => 'paperback',
                'is_active' => true,
                'extra_covers' => [
                    ['cover_type' => 'hardcover', 'price' => 189000, 'stock' => 12],
                ],
            ],
            [
                'id' => 6,
                'category_id' => 5,
                'title' => 'Nuôi Con Không Phải Là Cuộc Chiến',
                'slug' => 'nuoi-con-khong-phai-la-cuoc-chien',
                'author' => 'Bubu Hương, Mẹ Ong Bông, Hatchan',
                'publisher' => 'NXB Lao Động',
                'isbn' => '9786049723456',
                'publish_year' => 2021,
                'pages' => 368,
                'price' => 129000,
                'stock' => 50,
                'description' => 'Cẩm nang hướng dẫn rèn nếp sinh hoạt EASY, tự ngủ và ăn dặm khoa học giúp mẹ nhàn tênh và con vui khỏe.',
                'cover_type' => 'paperback',
                'is_active' => true,
                'extra_covers' => [],
            ],
            [
                'id' => 7,
                'category_id' => 5,
                'title' => 'Để Con Được Ốm',
                'slug' => 'de-con-duoc-om',
                'author' => 'BS. Nguyễn Trí Đoàn & Uyên Bùi',
                'publisher' => 'NXB Thế Giới',
                'isbn' => '9786047768901',
                'publish_year' => 2020,
                'pages' => 312,
                'price' => 115000,
                'stock' => 60,
                'description' => 'Giải đáp những hiểu lầm phổ biến trong chăm sóc sức khỏe nhi khoa dựa trên y học chứng cứ hiện đại.',
                'cover_type' => 'paperback',
                'is_active' => true,
                'extra_covers' => [
                    ['cover_type' => 'hardcover', 'price' => 165000, 'stock' => 15],
                ],
            ],
            [
                'id' => 8,
                'category_id' => 5,
                'title' => 'Người Mẹ Tốt Hơn Là Người Thầy Tốt',
                'slug' => 'nguoi-me-tot-hon-la-nguoi-thay-tot',
                'author' => 'Doãn Kiến Lợi',
                'publisher' => 'NXB Văn Học',
                'isbn' => '9786049912345',
                'publish_year' => 2019,
                'pages' => 456,
                'price' => 142000,
                'stock' => 35,
                'description' => 'Những kinh nghiệm giáo dục gia đình thực tế giúp con hình thành thói quen đọc sách, tự giác và nhân ái.',
                'cover_type' => 'paperback',
                'is_active' => true,
                'extra_covers' => [],
            ],
            [
                'id' => 9,
                'category_id' => 5,
                'title' => 'Phát Triển Trí Não Toàn Diện Cho Trẻ',
                'slug' => 'phat-trien-tri-nao-toan-dien-cho-tre',
                'author' => 'Daniel J. Siegel & Tina Payne Bryson',
                'publisher' => 'NXB Thế Giới',
                'isbn' => '9786047781234',
                'publish_year' => 2021,
                'pages' => 288,
                'price' => 119000,
                'stock' => 32,
                'description' => '12 chiến lược đột phá dựa trên khoa học thần kinh giúp cha mẹ chuyển hóa cơn ăn vạ thành cơ hội phát triển trí tuệ.',
                'cover_type' => 'paperback',
                'is_active' => true,
                'extra_covers' => [
                    ['cover_type' => 'hardcover', 'price' => 169000, 'stock' => 10],
                ],
            ],
            [
                'id' => 10,
                'category_id' => 5,
                'title' => 'Nói Sao Cho Trẻ Chịu Nghe & Nghe Sao Cho Trẻ Chịu Nói',
                'slug' => 'noi-sao-cho-tre-chiu-nghe-va-nghe-sao-cho-tre-chiu-noi',
                'author' => 'Adele Faber & Elaine Mazlish',
                'publisher' => 'NXB Lao Động',
                'isbn' => '9786049845678',
                'publish_year' => 2020,
                'pages' => 352,
                'price' => 128000,
                'stock' => 48,
                'description' => 'Kỹ năng giao tiếp thực hành giúp cha mẹ thấu hiểu cảm xúc của con và giảm xung đột trong gia đình.',
                'cover_type' => 'paperback',
                'is_active' => true,
                'extra_covers' => [],
            ],
            [
                'id' => 11,
                'category_id' => 5,
                'title' => 'Đọc Sách Cùng Con',
                'slug' => 'doc-sach-cung-con',
                'author' => 'Jim Trelease',
                'publisher' => 'NXB Thế Giới',
                'isbn' => '9786047756789',
                'publish_year' => 2020,
                'pages' => 392,
                'price' => 139000,
                'stock' => 28,
                'description' => 'Hướng dẫn cách đọc to thành tiếng mỗi ngày để khơi dậy niềm đam mê đọc sách và vốn từ vựng cho trẻ từ nhỏ.',
                'cover_type' => 'paperback',
                'is_active' => true,
                'extra_covers' => [],
            ],
            [
                'id' => 12,
                'category_id' => 5,
                'title' => 'Phương Pháp Giáo Dục Con Của Người Do Thái',
                'slug' => 'phuong-phap-giao-duc-con-cua-nguoi-do-thai',
                'author' => 'Trần Hân',
                'publisher' => 'NXB Phụ Nữ Việt Nam',
                'isbn' => '9786045689012',
                'publish_year' => 2019,
                'pages' => 296,
                'price' => 98000,
                'stock' => 42,
                'description' => 'Tổng hợp các nguyên tắc nuôi dưỡng tư duy phản biện, tinh thần hiếu học và kỹ năng quản lý tài chính cho trẻ.',
                'cover_type' => 'paperback',
                'is_active' => true,
                'extra_covers' => [],
            ],
            [
                'id' => 13,
                'category_id' => 5,
                'title' => 'Bí Quyết Nuôi Dạy Con Của Người Nhật',
                'slug' => 'bi-quyet-nuoi-day-con-cua-nguoi-nhat',
                'author' => 'Akihisa Shimizu',
                'publisher' => 'NXB Lao Động',
                'isbn' => '9786049689012',
                'publish_year' => 2020,
                'pages' => 244,
                'price' => 85000,
                'stock' => 38,
                'description' => 'Phương pháp rèn luyện tính tự lập, lễ phép, ngăn nắp và sự kiên trì cho trẻ theo văn hóa giáo dục Nhật Bản.',
                'cover_type' => 'paperback',
                'is_active' => true,
                'extra_covers' => [],
            ],
            [
                'id' => 14,
                'category_id' => 5,
                'title' => 'Trí Tuệ Xúc Cảm Của Trẻ',
                'slug' => 'tri-tue-xuc-cam-cua-tre',
                'author' => 'John Gottman',
                'publisher' => 'NXB Thế Giới',
                'isbn' => '9786047794567',
                'publish_year' => 2021,
                'pages' => 328,
                'price' => 126000,
                'stock' => 30,
                'description' => '5 bước huấn luyện cảm xúc giúp trẻ nhận diện, gọi tên và làm chủ cảm xúc để trưởng thành vững vàng.',
                'cover_type' => 'paperback',
                'is_active' => true,
                'extra_covers' => [
                    ['cover_type' => 'hardcover', 'price' => 178000, 'stock' => 8],
                ],
            ],
            [
                'id' => 15,
                'category_id' => 5,
                'title' => 'Con Nghĩ Đi, Mẹ Không Biết!',
                'slug' => 'con-nghi-di-me-khong-biet',
                'author' => 'Thu Hà',
                'publisher' => 'NXB Phụ Nữ Việt Nam',
                'isbn' => '9786045691234',
                'publish_year' => 2020,
                'pages' => 264,
                'price' => 92000,
                'stock' => 52,
                'description' => 'Những câu chuyện gần gũi truyền cảm hứng để cha mẹ buông bớt lo âu, trao quyền tự quyết và đồng hành cùng con.',
                'cover_type' => 'paperback',
                'is_active' => true,
                'extra_covers' => [],
            ],
            [
                'id' => 16,
                'category_id' => 5,
                'title' => 'Em Phải Đến Harvard Học Kinh Tế',
                'slug' => 'em-phai-den-harvard-hoc-kinh-te',
                'author' => 'Lưu Vệ Hoa & Trương Hân Vũ',
                'publisher' => 'NXB Phụ Nữ Việt Nam',
                'isbn' => '9786045671122',
                'publish_year' => 2019,
                'pages' => 448,
                'price' => 136000,
                'stock' => 34,
                'description' => 'Nhật ký nuôi dạy con gái Lưu Diệc Đình từ thuở lọt lòng tới khi trúng tuyển vào bốn trường đại học hàng đầu nước Mỹ.',
                'cover_type' => 'paperback',
                'is_active' => true,
                'extra_covers' => [],
            ],

            // Danh mục: Kinh tế
            [
                'id' => 17,
                'category_id' => 3,
                'title' => 'Cha Giàu Cha Nghèo',
                'slug' => 'cha-giau-cha-ngheo',
                'author' => 'Robert T. Kiyosaki',
                'publisher' => 'NXB Trẻ',
                'isbn' => '9786041162341',
                'publish_year' => 2020,
                'pages' => 328,
                'price' => 125000,
                'stock' => 50,
                'description' => 'So sánh hai tư duy tài chính đối lập, nhấn mạnh vai trò của giáo dục tài chính và đầu tư tạo dòng tiền.',
                'cover_type' => 'paperback',
                'is_active' => true,
                'extra_covers' => [],
            ],
            [
                'id' => 18,
                'category_id' => 3,
                'title' => 'Nhà Đầu Tư Thông Minh',
                'slug' => 'nha-dau-tu-thong-minh',
                'author' => 'Benjamin Graham',
                'publisher' => 'NXB Thế Giới',
                'isbn' => '9786047789123',
                'publish_year' => 2021,
                'pages' => 632,
                'price' => 199000,
                'stock' => 30,
                'description' => 'Cuốn sách nền tảng về triết lý đầu tư giá trị và nguyên tắc biên độ an toàn trên thị trường chứng khoán.',
                'cover_type' => 'paperback',
                'is_active' => true,
                'extra_covers' => [
                    ['cover_type' => 'hardcover', 'price' => 269000, 'stock' => 15],
                ],
            ],
            [
                'id' => 19,
                'category_id' => 3,
                'title' => 'Từ Tốt Đến Vĩ Đại',
                'slug' => 'tu-tot-den-vi-dai',
                'author' => 'Jim Collins',
                'publisher' => 'NXB Trẻ',
                'isbn' => '9786041134567',
                'publish_year' => 2019,
                'pages' => 424,
                'price' => 145000,
                'stock' => 35,
                'description' => 'Nghiên cứu lý giải yếu tố lãnh đạo, văn hóa kỷ luật và chiến lược giúp doanh nghiệp bứt phá bền vững.',
                'cover_type' => 'paperback',
                'is_active' => true,
                'extra_covers' => [],
            ],
            [
                'id' => 20,
                'category_id' => 3,
                'title' => 'Khởi Nghiệp Tinh Gọn',
                'slug' => 'khoi-nghiep-tinh-gon',
                'author' => 'Eric Ries',
                'publisher' => 'NXB Công Thương',
                'isbn' => '9786049876543',
                'publish_year' => 2020,
                'pages' => 384,
                'price' => 139000,
                'stock' => 24,
                'description' => 'Phương pháp xây dựng startup dựa trên thử nghiệm nhanh, sản phẩm khả dụng tối thiểu và đo lường dữ liệu thực.',
                'cover_type' => 'paperback',
                'is_active' => true,
                'extra_covers' => [],
            ],

            // Danh mục: Lịch sử - Chính trị
            [
                'id' => 21,
                'category_id' => 4,
                'title' => 'Chiến Tranh Tiền Tệ',
                'slug' => 'chien-tranh-tien-te',
                'author' => 'Song Hongbing',
                'publisher' => 'NXB Lao Động',
                'isbn' => '9786049765432',
                'publish_year' => 2019,
                'pages' => 568,
                'price' => 158000,
                'stock' => 22,
                'description' => 'Phân tích lịch sử hệ thống tài chính ngân hàng toàn cầu và ảnh hưởng của dòng tiền qua các thời kỳ.',
                'cover_type' => 'paperback',
                'is_active' => true,
                'extra_covers' => [],
            ],

            // Danh mục: Kinh tế
            [
                'id' => 22,
                'category_id' => 3,
                'title' => 'Tâm Lý Học Về Tiền',
                'slug' => 'tam-ly-hoc-ve-tien',
                'author' => 'Morgan Housel',
                'publisher' => 'NXB Dân Trí',
                'isbn' => '9786043312456',
                'publish_year' => 2021,
                'pages' => 384,
                'price' => 149000,
                'stock' => 65,
                'description' => '19 câu chuyện ngắn làm rõ cách hành vi và cảm xúc chi phối quyết định tài chính nhiều hơn các công thức.',
                'cover_type' => 'paperback',
                'is_active' => true,
                'extra_covers' => [
                    ['cover_type' => 'hardcover', 'price' => 210000, 'stock' => 18],
                ],
            ],
            [
                'id' => 23,
                'category_id' => 3,
                'title' => 'Không Đến Một (Zero to One)',
                'slug' => 'khong-den-mot-zero-to-one',
                'author' => 'Peter Thiel',
                'publisher' => 'NXB Thế Giới',
                'isbn' => '9786047765123',
                'publish_year' => 2020,
                'pages' => 268,
                'price' => 115000,
                'stock' => 40,
                'description' => 'Góc nhìn đột phá về sáng tạo công nghệ và cách tạo ra giá trị hoàn toàn mới thay vì cạnh tranh sao chép.',
                'cover_type' => 'paperback',
                'is_active' => true,
                'extra_covers' => [],
            ],
            [
                'id' => 24,
                'category_id' => 3,
                'title' => 'Bí Mật Tư Duy Triệu Phú',
                'slug' => 'bi-mat-tu-duy-trieu-phu',
                'author' => 'T. Harv Eker',
                'publisher' => 'NXB Tổng Hợp TP.HCM',
                'isbn' => '9786045891234',
                'publish_year' => 2019,
                'pages' => 296,
                'price' => 108000,
                'stock' => 42,
                'description' => 'Khám phá kế hoạch tài chính trong tâm thức và 17 nguyên tắc quản lý tiền bạc hiệu quả.',
                'cover_type' => 'paperback',
                'is_active' => true,
                'extra_covers' => [],
            ],
            [
                'id' => 25,
                'category_id' => 3,
                'title' => 'Kinh Tế Học Hài Hước',
                'slug' => 'kinh-te-hoc-hai-huoc',
                'author' => 'Steven D. Levitt & Stephen J. Dubner',
                'publisher' => 'NXB Lao Động Xã Hội',
                'isbn' => '9786046543210',
                'publish_year' => 2018,
                'pages' => 360,
                'price' => 129000,
                'stock' => 20,
                'description' => 'Ứng dụng tư duy kinh tế học và dữ liệu thống kê để giải mã những nghịch lý thú vị trong đời sống.',
                'cover_type' => 'paperback',
                'is_active' => true,
                'extra_covers' => [],
            ],
            [
                'id' => 26,
                'category_id' => 3,
                'title' => 'Chiến Lược Đại Dương Xanh',
                'slug' => 'chien-luoc-dai-duong-xanh',
                'author' => 'W. Chan Kim & Renée Mauborgne',
                'publisher' => 'NXB Thế Giới',
                'isbn' => '9786047798201',
                'publish_year' => 2021,
                'pages' => 376,
                'price' => 165000,
                'stock' => 28,
                'description' => 'Khung chiến lược giúp doanh nghiệp mở ra khoảng trống thị trường mới không còn cạnh tranh khốc liệt.',
                'cover_type' => 'paperback',
                'is_active' => true,
                'extra_covers' => [
                    ['cover_type' => 'hardcover', 'price' => 235000, 'stock' => 10],
                ],
            ],
            [
                'id' => 27,
                'category_id' => 3,
                'title' => 'Nghĩ Giàu Và Làm Giàu',
                'slug' => 'nghi-giau-va-lam-giau',
                'author' => 'Napoleon Hill',
                'publisher' => 'NXB Tổng Hợp TP.HCM',
                'isbn' => '9786043289104',
                'publish_year' => 2020,
                'pages' => 400,
                'price' => 118000,
                'stock' => 55,
                'description' => '13 nguyên tắc kinh điển đúc kết từ hơn 500 doanh nhân thành đạt về khát vọng, niềm tin và kế hoạch hành động.',
                'cover_type' => 'paperback',
                'is_active' => true,
                'extra_covers' => [],
            ],

            // Danh mục: Tiểu sử - Hồi ký
            [
                'id' => 28,
                'category_id' => 6,
                'title' => 'Gã Nghiện Giày (Shoe Dog)',
                'slug' => 'ga-nghien-giay-shoe-dog',
                'author' => 'Phil Knight',
                'publisher' => 'NXB Lao Động',
                'isbn' => '9786049712345',
                'publish_year' => 2019,
                'pages' => 496,
                'price' => 168000,
                'stock' => 36,
                'description' => 'Hồi ký chân thực của nhà sáng lập Nike về hành trình khởi nghiệp đầy biến cố từ số vốn 50 USD vay mượn.',
                'cover_type' => 'paperback',
                'is_active' => true,
                'extra_covers' => [
                    ['cover_type' => 'hardcover', 'price' => 229000, 'stock' => 12],
                ],
            ],

            // Danh mục: Kinh tế
            [
                'id' => 29,
                'category_id' => 3,
                'title' => 'Đo Lường Những Điều Quan Trọng (Measure What Matters)',
                'slug' => 'do-luong-nhung-dieu-quan-trong',
                'author' => 'John Doerr',
                'publisher' => 'NXB Dân Trí',
                'isbn' => '9786043401122',
                'publish_year' => 2021,
                'pages' => 368,
                'price' => 159000,
                'stock' => 26,
                'description' => 'Hướng dẫn áp dụng hệ thống quản trị mục tiêu OKRs đã giúp Google, Intel và nhiều tập đoàn tăng trưởng mạnh mẽ.',
                'cover_type' => 'paperback',
                'is_active' => true,
                'extra_covers' => [],
            ],

            // Danh mục: Văn học
            [
                'id' => 30,
                'category_id' => 1,
                'title' => 'Số Đỏ',
                'slug' => 'so-do',
                'author' => 'Vũ Trọng Phụng',
                'publisher' => 'NXB Văn Học',
                'isbn' => '9786049811029',
                'publish_year' => 2019,
                'pages' => 240,
                'price' => 68000,
                'stock' => 30,
                'description' => 'Tiểu thuyết trào phúng kinh điển khắc họa xã hội thành thị Việt Nam những năm 1930 qua nhân vật Xuân Tóc Đỏ.',
                'cover_type' => 'paperback',
                'is_active' => true,
                'extra_covers' => [],
            ],
            [
                'id' => 31,
                'category_id' => 1,
                'title' => 'Dế Mèn Phiêu Lưu Ký',
                'slug' => 'de-men-phieu-luu-ky',
                'author' => 'Tô Hoài',
                'publisher' => 'NXB Kim Đồng',
                'isbn' => '9786042223416',
                'publish_year' => 2021,
                'pages' => 184,
                'price' => 55000,
                'stock' => 60,
                'description' => 'Chuyến phiêu lưu kỳ thú qua thế giới loài vật của chú Dế Mèn, đề cao tình bạn và khát vọng hòa bình.',
                'cover_type' => 'paperback',
                'is_active' => true,
                'extra_covers' => [
                    ['cover_type' => 'hardcover', 'price' => 110000, 'stock' => 20],
                ],
            ],
            [
                'id' => 32,
                'category_id' => 1,
                'title' => 'Mắt Biếc',
                'slug' => 'mat-biec',
                'author' => 'Nguyễn Nhật Ánh',
                'publisher' => 'NXB Trẻ',
                'isbn' => '9786041145672',
                'publish_year' => 2019,
                'pages' => 300,
                'price' => 110000,
                'stock' => 50,
                'description' => 'Câu chuyện tình đơn phương day dứt của chàng trai Ngạn dành cho cô bạn thuở nhỏ Hà Lan ở làng Đo Đo.',
                'cover_type' => 'paperback',
                'is_active' => true,
                'extra_covers' => [
                    ['cover_type' => 'hardcover', 'price' => 165000, 'stock' => 12],
                ],
            ],
            [
                'id' => 33,
                'category_id' => 1,
                'title' => 'Rừng Na Uy',
                'slug' => 'rung-na-uy',
                'author' => 'Haruki Murakami',
                'publisher' => 'NXB Hội Nhà Văn',
                'isbn' => '9786049923456',
                'publish_year' => 2020,
                'pages' => 556,
                'price' => 145000,
                'stock' => 25,
                'description' => 'Hồi ức sâu lắng về tuổi trẻ, tình yêu và sự mất mát của Toru Watanabe tại Tokyo thập niên 1960.',
                'cover_type' => 'paperback',
                'is_active' => true,
                'extra_covers' => [],
            ],
            [
                'id' => 34,
                'category_id' => 1,
                'title' => 'Ông Già Và Biển Cả',
                'slug' => 'ong-gia-va-bien-ca',
                'author' => 'Ernest Hemingway',
                'publisher' => 'NXB Văn Học',
                'isbn' => '9786049672341',
                'publish_year' => 2018,
                'pages' => 148,
                'price' => 58000,
                'stock' => 35,
                'description' => 'Cuộc đối đầu kiên cường giữa ông lão đánh cá Santiago và con cá kiếm khổng lồ giữa đại dương bao la.',
                'cover_type' => 'paperback',
                'is_active' => true,
                'extra_covers' => [],
            ],
            [
                'id' => 35,
                'category_id' => 1,
                'title' => 'Không Gia Đình',
                'slug' => 'khong-gia-dinh',
                'author' => 'Hector Malot',
                'publisher' => 'NXB Văn Học',
                'isbn' => '9786049984129',
                'publish_year' => 2020,
                'pages' => 584,
                'price' => 129000,
                'stock' => 28,
                'description' => 'Hành trình lưu lạc đầy nghị lực của cậu bé mồ côi Rémi cùng gánh xiếc rong của cụ Vitalis trên khắp nước Pháp.',
                'cover_type' => 'paperback',
                'is_active' => true,
                'extra_covers' => [
                    ['cover_type' => 'hardcover', 'price' => 189000, 'stock' => 10],
                ],
            ],
            [
                'id' => 36,
                'category_id' => 1,
                'title' => 'Giết Con Chim Nhại',
                'slug' => 'giet-con-chim-nhai',
                'author' => 'Harper Lee',
                'publisher' => 'NXB Hội Nhà Văn',
                'isbn' => '9786043215678',
                'publish_year' => 2021,
                'pages' => 420,
                'price' => 125000,
                'stock' => 40,
                'description' => 'Góc nhìn trong trẻo của cô bé Scout về công lý, lòng nhân ái và định kiến chủng tộc ở miền Nam nước Mỹ.',
                'cover_type' => 'paperback',
                'is_active' => true,
                'extra_covers' => [],
            ],
            [
                'id' => 37,
                'category_id' => 1,
                'title' => 'Hoàng Tử Bé',
                'slug' => 'hoang-tu-be',
                'author' => 'Antoine de Saint-Exupéry',
                'publisher' => 'NXB Hội Nhà Văn',
                'isbn' => '9786043567890',
                'publish_year' => 2022,
                'pages' => 120,
                'price' => 65000,
                'stock' => 55,
                'description' => 'Tác phẩm ngụ ngôn giàu chất thơ về tình bạn, tình yêu và cách nhìn thế giới bằng trái tim thuần khiết.',
                'cover_type' => 'paperback',
                'is_active' => true,
                'extra_covers' => [
                    ['cover_type' => 'hardcover', 'price' => 120000, 'stock' => 25],
                ],
            ],
            [
                'id' => 38,
                'category_id' => 1,
                'title' => 'Tôi Thấy Hoa Vàng Trên Cỏ Xanh',
                'slug' => 'toi-thay-hoa-vang-tren-co-xanh',
                'author' => 'Nguyễn Nhật Ánh',
                'publisher' => 'NXB Trẻ',
                'isbn' => '9786041189234',
                'publish_year' => 2020,
                'pages' => 378,
                'price' => 125000,
                'stock' => 48,
                'description' => 'Những mảnh ký ức tuổi thơ trong sáng, hồn nhiên và cảm động về tình anh em ở một làng quê nghèo.',
                'cover_type' => 'paperback',
                'is_active' => true,
                'extra_covers' => [],
            ],
            [
                'id' => 39,
                'category_id' => 1,
                'title' => 'Trăm Năm Cô Đơn',
                'slug' => 'tram-nam-co-don',
                'author' => 'Gabriel García Márquez',
                'publisher' => 'NXB Văn Học',
                'isbn' => '9786049956712',
                'publish_year' => 2020,
                'pages' => 544,
                'price' => 165000,
                'stock' => 20,
                'description' => 'Kiệt tác hiện thực huyền ảo kể về bảy thế hệ dòng họ Buendía tại ngôi làng hư cấu Macondo.',
                'cover_type' => 'paperback',
                'is_active' => true,
                'extra_covers' => [
                    ['cover_type' => 'hardcover', 'price' => 240000, 'stock' => 8],
                ],
            ],
            [
                'id' => 40,
                'category_id' => 1,
                'title' => 'Tội Ác Và Hình Phạt',
                'slug' => 'toi-ac-va-hinh-phat',
                'author' => 'Fyodor Dostoevsky',
                'publisher' => 'NXB Văn Học',
                'isbn' => '9786043678123',
                'publish_year' => 2021,
                'pages' => 680,
                'price' => 185000,
                'stock' => 18,
                'description' => 'Khám phá giằng xé tâm lý, đạo đức và sự cứu rỗi của chàng sinh viên nghèo Raskolnikov tại Saint Petersburg.',
                'cover_type' => 'paperback',
                'is_active' => true,
                'extra_covers' => [],
            ],

            // Danh mục: Lịch sử - Chính trị
            [
                'id' => 41,
                'category_id' => 4,
                'title' => 'Chiến Tranh Và Hòa Bình',
                'slug' => 'chien-tranh-va-hoa-binh',
                'author' => 'Lev Tolstoy',
                'publisher' => 'NXB Văn Học',
                'isbn' => '9786049845123',
                'publish_year' => 2019,
                'pages' => 1224,
                'price' => 295000,
                'stock' => 12,
                'description' => 'Sử thi đồ sộ tái hiện xã hội nước Nga và số phận năm gia đình quý tộc trong cuộc chiến chống Napoleon.',
                'cover_type' => 'hardcover',
                'is_active' => true,
                'extra_covers' => [],
            ],

            // Danh mục: Văn học
            [
                'id' => 42,
                'category_id' => 1,
                'title' => 'Chí Phèo',
                'slug' => 'chi-pheo',
                'author' => 'Nam Cao',
                'publisher' => 'NXB Văn Học',
                'isbn' => '9786041190456',
                'publish_year' => 2020,
                'pages' => 216,
                'price' => 56000,
                'stock' => 44,
                'description' => 'Tuyển tập truyện ngắn hiện thực phê phán xuất sắc của Nam Cao về bi kịch tha hóa và khát vọng lương thiện.',
                'cover_type' => 'paperback',
                'is_active' => true,
                'extra_covers' => [],
            ],

            // Danh mục: Tâm lý - Kỹ năng sống
            [
                'id' => 43,
                'category_id' => 2,
                'title' => 'Thói Quen Nguyên Tử (Atomic Habits)',
                'slug' => 'thoi-quen-nguyen-tu',
                'author' => 'James Clear',
                'publisher' => 'NXB Thế Giới',
                'isbn' => '9786047791234',
                'publish_year' => 2021,
                'pages' => 396,
                'price' => 169000,
                'stock' => 70,
                'description' => 'Phương pháp khoa học giúp xây dựng thói quen tốt và loại bỏ thói quen xấu nhờ những cải thiện nhỏ 1% mỗi ngày.',
                'cover_type' => 'paperback',
                'is_active' => true,
                'extra_covers' => [
                    ['cover_type' => 'hardcover', 'price' => 229000, 'stock' => 20],
                ],
            ],
            [
                'id' => 44,
                'category_id' => 2,
                'title' => 'Tư Duy Nhanh Và Chậm',
                'slug' => 'tu-duy-nhanh-va-cham',
                'author' => 'Daniel Kahneman',
                'publisher' => 'NXB Thế Giới',
                'isbn' => '9786047754321',
                'publish_year' => 2020,
                'pages' => 612,
                'price' => 215000,
                'stock' => 34,
                'description' => 'Phân tích hai hệ thống tư duy của não bộ và các thiên kiến nhận thức ảnh hưởng đến quyết định hằng ngày.',
                'cover_type' => 'paperback',
                'is_active' => true,
                'extra_covers' => [
                    ['cover_type' => 'hardcover', 'price' => 285000, 'stock' => 12],
                ],
            ],
            [
                'id' => 45,
                'category_id' => 2,
                'title' => '7 Thói Quen Hiệu Quả',
                'slug' => '7-thoi-quen-hieu-qua',
                'author' => 'Stephen R. Covey',
                'publisher' => 'NXB Tổng Hợp TP.HCM',
                'isbn' => '9786045876543',
                'publish_year' => 2019,
                'pages' => 496,
                'price' => 158000,
                'stock' => 38,
                'description' => 'Khung nguyên tắc rèn luyện tính chủ động, ưu tiên việc quan trọng và hợp tác cùng thắng để phát triển toàn diện.',
                'cover_type' => 'paperback',
                'is_active' => true,
                'extra_covers' => [],
            ],
            [
                'id' => 46,
                'category_id' => 2,
                'title' => 'Đời Ngắn Đừng Ngủ Dài',
                'slug' => 'doi-ngan-dung-ngu-dai',
                'author' => 'Robin Sharma',
                'publisher' => 'NXB Trẻ',
                'isbn' => '9786041123456',
                'publish_year' => 2018,
                'pages' => 228,
                'price' => 75000,
                'stock' => 45,
                'description' => '101 bài học ngắn gọn truyền cảm hứng sống kỷ luật, tích cực và trân trọng từng ngày.',
                'cover_type' => 'paperback',
                'is_active' => true,
                'extra_covers' => [],
            ],
            [
                'id' => 47,
                'category_id' => 2,
                'title' => 'Dám Bị Ghét',
                'slug' => 'dam-bi-ghet',
                'author' => 'Ichiro Kishimi & Fumitake Koga',
                'publisher' => 'NXB Dân Trí',
                'isbn' => '9786043145678',
                'publish_year' => 2020,
                'pages' => 328,
                'price' => 96000,
                'stock' => 52,
                'description' => 'Cuộc đối thoại dựa trên tâm lý học Adler về tự do tinh thần, phân tách nhiệm vụ và lòng can đảm sống thật.',
                'cover_type' => 'paperback',
                'is_active' => true,
                'extra_covers' => [],
            ],
            [
                'id' => 48,
                'category_id' => 2,
                'title' => 'Đọc Vị Bất Kỳ Ai',
                'slug' => 'doc-vi-bat-ky-ai',
                'author' => 'David J. Lieberman',
                'publisher' => 'NXB Lao Động',
                'isbn' => '9786049654321',
                'publish_year' => 2019,
                'pages' => 240,
                'price' => 89000,
                'stock' => 40,
                'description' => 'Hướng dẫn nhận diện ngôn ngữ cơ thể, biểu cảm và tâm lý đằng sau hành vi giao tiếp.',
                'cover_type' => 'paperback',
                'is_active' => true,
                'extra_covers' => [],
            ],

            // Danh mục: Tiểu sử - Hồi ký
            [
                'id' => 49,
                'category_id' => 6,
                'title' => 'Tuổi Trẻ Đáng Giá Bao Nhiêu',
                'slug' => 'tuoi-tre-dang-gia-bao-nhieu',
                'author' => 'Rosie Nguyễn',
                'publisher' => 'NXB Hội Nhà Văn',
                'isbn' => '9786049612345',
                'publish_year' => 2018,
                'pages' => 285,
                'price' => 90000,
                'stock' => 60,
                'description' => 'Những chia sẻ thực tế về tinh thần tự học, trải nghiệm và định hướng nghề nghiệp cho người trẻ.',
                'cover_type' => 'paperback',
                'is_active' => true,
                'extra_covers' => [],
            ],

            // Danh mục: Tâm lý - Kỹ năng sống
            [
                'id' => 50,
                'category_id' => 2,
                'title' => 'Nghệ Thuật Tinh Tế Của Việc Đếch Quan Tâm',
                'slug' => 'nghe-thuat-tinh-te-cua-viec-dech-quan-tam',
                'author' => 'Mark Manson',
                'publisher' => 'NXB Văn Học',
                'isbn' => '9786049934567',
                'publish_year' => 2020,
                'pages' => 264,
                'price' => 105000,
                'stock' => 48,
                'description' => 'Góc nhìn thẳng thắn giúp bạn chọn lọc giá trị cốt lõi và ngừng lãng phí năng lượng vào điều vụn vặt.',
                'cover_type' => 'paperback',
                'is_active' => true,
                'extra_covers' => [],
            ],
            [
                'id' => 51,
                'category_id' => 2,
                'title' => 'Trên Đường Băng',
                'slug' => 'tren-duong-bang',
                'author' => 'Tony Buổi Sáng',
                'publisher' => 'NXB Trẻ',
                'isbn' => '9786041143210',
                'publish_year' => 2019,
                'pages' => 308,
                'price' => 80000,
                'stock' => 65,
                'description' => 'Tập hợp những câu chuyện gần gũi về hành trang thái độ, kỹ năng và tri thức dành cho người trẻ lập nghiệp.',
                'cover_type' => 'paperback',
                'is_active' => true,
                'extra_covers' => [],
            ],
            [
                'id' => 52,
                'category_id' => 2,
                'title' => 'Làm Ra Làm, Chơi Ra Chơi (Deep Work)',
                'slug' => 'deep-work-lam-ra-lam-choi-ra-choi',
                'author' => 'Cal Newport',
                'publisher' => 'NXB Thế Giới',
                'isbn' => '9786047741188',
                'publish_year' => 2021,
                'pages' => 332,
                'price' => 138000,
                'stock' => 36,
                'description' => 'Chiến lược rèn luyện khả năng tập trung sâu để tạo ra giá trị vượt trội trong thế giới đầy xao nhãng.',
                'cover_type' => 'paperback',
                'is_active' => true,
                'extra_covers' => [
                    ['cover_type' => 'hardcover', 'price' => 195000, 'stock' => 10],
                ],
            ],
            [
                'id' => 53,
                'category_id' => 2,
                'title' => 'Quẳng Gánh Lo Đi Và Vui Sống',
                'slug' => 'quang-ganh-lo-di-va-vui-song',
                'author' => 'Dale Carnegie',
                'publisher' => 'NXB Tổng Hợp TP.HCM',
                'isbn' => '9786043390011',
                'publish_year' => 2020,
                'pages' => 312,
                'price' => 88000,
                'stock' => 54,
                'description' => 'Các phương pháp thiết thực giúp kiểm soát lo âu, giải tỏa căng thẳng và nuôi dưỡng tinh thần lạc quan.',
                'cover_type' => 'paperback',
                'is_active' => true,
                'extra_covers' => [],
            ],
            [
                'id' => 54,
                'category_id' => 2,
                'title' => 'Hiểu Về Trái Tim',
                'slug' => 'hieu-ve-trai-tim',
                'author' => 'Minh Niệm',
                'publisher' => 'NXB Tổng Hợp TP.HCM',
                'isbn' => '9786045861199',
                'publish_year' => 2021,
                'pages' => 480,
                'price' => 158000,
                'stock' => 46,
                'description' => '50 bài viết sâu sắc về cảm xúc con người giúp chuyển hóa khổ đau và nuôi dưỡng bình an nội tâm.',
                'cover_type' => 'paperback',
                'is_active' => true,
                'extra_covers' => [
                    ['cover_type' => 'hardcover', 'price' => 220000, 'stock' => 14],
                ],
            ],
        ];
    }

    private function resolveBookCoverImage(string $slug, string $title, string $author, int $categoryId, string $publisher = ''): string
    {
        if (app()->runningUnitTests()) {
            return $this->ensureDemoCoverSvg($slug, $title, $author, $categoryId, $publisher);
        }

        $directory = public_path('images/demo');

        if (! is_dir($directory)) {
            mkdir($directory, 0755, true);
        }

        foreach (['jpg', 'jpeg', 'png', 'webp', 'svg'] as $extension) {
            if (file_exists("{$directory}/{$slug}.{$extension}")) {
                return "images/demo/{$slug}.{$extension}";
            }
        }

        try {
            $response = Http::timeout(5)->get('https://www.googleapis.com/books/v1/volumes', [
                'q' => "intitle:{$title} inauthor:{$author}",
                'maxResults' => 1,
            ]);

            $thumbnail = $response->json('items.0.volumeInfo.imageLinks.thumbnail')
                ?? $response->json('items.0.volumeInfo.imageLinks.smallThumbnail');

            if (is_string($thumbnail) && $thumbnail !== '') {
                $imageUrl = str_replace(['http://', '&edge=curl'], ['https://', ''], $thumbnail);
                $imageBinary = Http::timeout(8)->get($imageUrl);

                if ($imageBinary->successful() && strlen($imageBinary->body()) > 1024) {
                    file_put_contents("{$directory}/{$slug}.jpg", $imageBinary->body());

                    return "images/demo/{$slug}.jpg";
                }
            }
        } catch (Throwable) {
            // Bỏ qua lỗi mạng và chuyển sang tạo ảnh bìa SVG nội bộ
        }

        return $this->ensureDemoCoverSvg($slug, $title, $author, $categoryId, $publisher);
    }

    private function ensureDemoCoverSvg(string $slug, string $title, string $author, int $categoryId, string $publisher = ''): string
    {
        $relativePath = "images/demo/{$slug}.svg";
        $directory = public_path('images/demo');
        $filePath = "{$directory}/{$slug}.svg";

        if (! is_dir($directory)) {
            mkdir($directory, 0755, true);
        }

        [$startColor, $endColor, $accentColor, $categoryLabel] = match ($categoryId) {
            1 => ['#7c2d12', '#b45309', '#fde68a', 'VĂN HỌC'],
            2 => ['#4c1d95', '#7e22ce', '#e9d5ff', 'TÂM LÝ - KỸ NĂNG'],
            3 => ['#14532d', '#15803d', '#bbf7d0', 'KINH TẾ'],
            4 => ['#7f1d1d', '#b91c1c', '#fecaca', 'LỊCH SỬ - CHÍNH TRỊ'],
            5 => ['#0f766e', '#0284c7', '#bae6fd', 'NUÔI DẠY CON'],
            default => ['#1e3a8a', '#0f766e', '#bae6fd', 'TIỂU SỬ - HỒI KÝ'],
        };

        $safeCategory = htmlspecialchars($categoryLabel, ENT_QUOTES | ENT_XML1, 'UTF-8');
        $safeAuthor = htmlspecialchars($author, ENT_QUOTES | ENT_XML1, 'UTF-8');
        $safePublisher = htmlspecialchars($publisher, ENT_QUOTES | ENT_XML1, 'UTF-8');
        $titleLines = $this->wrapTitle($title, 18, 4);
        $titleElements = '';

        foreach ($titleLines as $index => $line) {
            $y = 175 + ($index * 36);
            $safeLine = htmlspecialchars($line, ENT_QUOTES | ENT_XML1, 'UTF-8');
            $titleElements .= "  <text x=\"44\" y=\"{$y}\" fill=\"#ffffff\" font-family=\"system-ui, -apple-system, sans-serif\" font-size=\"25\" font-weight=\"700\">{$safeLine}</text>\n";
        }

        $svg = <<<SVG
<svg xmlns="http://www.w3.org/2000/svg" width="400" height="560" viewBox="0 0 400 560">
  <defs>
    <linearGradient id="bg" x1="0%" y1="0%" x2="100%" y2="100%">
      <stop offset="0%" stop-color="{$startColor}" />
      <stop offset="100%" stop-color="{$endColor}" />
    </linearGradient>
  </defs>
  <rect width="400" height="560" rx="14" fill="url(#bg)" />
  <rect x="0" y="0" width="22" height="560" fill="#000000" fill-opacity="0.28" />
  <line x1="23" y1="0" x2="23" y2="560" stroke="#ffffff" stroke-opacity="0.18" stroke-width="1" />
  <circle cx="340" cy="95" r="90" fill="#ffffff" fill-opacity="0.06" />
  <circle cx="320" cy="490" r="120" fill="#000000" fill-opacity="0.12" />
  <rect x="44" y="46" width="180" height="26" rx="13" fill="#000000" fill-opacity="0.25" />
  <text x="56" y="63" fill="{$accentColor}" font-family="system-ui, -apple-system, sans-serif" font-size="11" font-weight="700" letter-spacing="1.5">{$safeCategory}</text>
{$titleElements}  <line x1="44" y1="345" x2="114" y2="345" stroke="{$accentColor}" stroke-width="3" stroke-linecap="round" />
  <text x="44" y="388" fill="#ffffff" fill-opacity="0.92" font-family="system-ui, -apple-system, sans-serif" font-size="17" font-weight="600">{$safeAuthor}</text>
  <text x="44" y="512" fill="#ffffff" fill-opacity="0.65" font-family="system-ui, -apple-system, sans-serif" font-size="13">{$safePublisher}</text>
</svg>
SVG;

        file_put_contents($filePath, $svg);

        return $relativePath;
    }

    /**
     * @return list<string>
     */
    private function wrapTitle(string $title, int $maxCharsPerLine, int $maxLines): array
    {
        $words = explode(' ', $title);
        $lines = [];
        $current = '';

        foreach ($words as $word) {
            $candidate = $current === '' ? $word : "{$current} {$word}";

            if (mb_strlen($candidate) <= $maxCharsPerLine) {
                $current = $candidate;

                continue;
            }

            if ($current !== '') {
                $lines[] = $current;
            }

            $current = $word;

            if (count($lines) >= $maxLines - 1) {
                break;
            }
        }

        if ($current !== '' && count($lines) < $maxLines) {
            $lines[] = $current;
        }

        return $lines;
    }
}
