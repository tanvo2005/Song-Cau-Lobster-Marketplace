<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Data\Auth\CreateAdminData;
use App\Services\Auth\CreateAdminService;
use App\Support\VietnamesePhoneNumber;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use RuntimeException;

final class CreateAdminCommand extends Command
{
    private const MIN_FULL_NAME_LENGTH = 2;

    private const MAX_FULL_NAME_LENGTH = 120;

    private const MAX_EMAIL_LENGTH = 190;

    private const MIN_PASSWORD_LENGTH = 8;

    protected $signature = 'sc-lobster:create-admin
        {--name= : Họ và tên quản trị viên}
        {--email= : Email đăng nhập của quản trị viên}
        {--phone= : Số điện thoại liên hệ của quản trị viên}';

    protected $description = 'Tạo tài khoản Quản trị viên (ADMIN) an toàn qua dòng lệnh';

    public function handle(CreateAdminService $createAdminService): int
    {
        $rawInput = $this->collectInput();
        $normalized = $this->normalizeInput($rawInput);

        $validator = Validator::make($normalized, $this->validationRules());

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $errorMessage) {
                $this->error($errorMessage);
            }

            return self::FAILURE;
        }

        $validated = $validator->validated();

        try {
            $admin = $createAdminService->create(new CreateAdminData(
                fullName: $validated['full_name'],
                email: $validated['email'],
                phone: $validated['phone'],
                password: $validated['password'],
            ));
        } catch (RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->info(__('auth.admin_created'));
        $this->line(sprintf('ID: %d | Email: %s | Vai trò: %s', $admin->id, $admin->email, $admin->role->code));

        return self::SUCCESS;
    }

    /**
     * @return array{full_name: string, email: string, phone: string, password: string, password_confirmation: string}
     */
    private function collectInput(): array
    {
        $nameOption = $this->option('name');
        $emailOption = $this->option('email');
        $phoneOption = $this->option('phone');

        $fullName = is_string($nameOption) && $nameOption !== ''
            ? $nameOption
            : (string) $this->ask('Họ và tên quản trị viên');

        $email = is_string($emailOption) && $emailOption !== ''
            ? $emailOption
            : (string) $this->ask('Email đăng nhập');

        $phone = is_string($phoneOption) && $phoneOption !== ''
            ? $phoneOption
            : (string) $this->ask('Số điện thoại liên hệ');

        // Không nhận mật khẩu qua option CLI để tránh lộ trong shell history/ps.
        $password = (string) $this->secret('Mật khẩu (tối thiểu 8 ký tự, gồm chữ cái và chữ số)');
        $passwordConfirmation = (string) $this->secret('Xác nhận mật khẩu');

        return [
            'full_name' => $fullName,
            'email' => $email,
            'phone' => $phone,
            'password' => $password,
            'password_confirmation' => $passwordConfirmation,
        ];
    }

    /**
     * @param  array{full_name: string, email: string, phone: string, password: string, password_confirmation: string}  $input
     * @return array{full_name: string, email: string, phone: string, password: string, password_confirmation: string}
     */
    private function normalizeInput(array $input): array
    {
        $normalizedPhone = VietnamesePhoneNumber::normalize($input['phone']);

        return [
            'full_name' => trim($input['full_name']),
            'email' => strtolower(trim($input['email'])),
            'phone' => $normalizedPhone ?? trim($input['phone']),
            'password' => $input['password'],
            'password_confirmation' => $input['password_confirmation'],
        ];
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    private function validationRules(): array
    {
        return [
            'full_name' => [
                'required',
                'string',
                'min:'.self::MIN_FULL_NAME_LENGTH,
                'max:'.self::MAX_FULL_NAME_LENGTH,
            ],
            'email' => [
                'required',
                'string',
                'email',
                'max:'.self::MAX_EMAIL_LENGTH,
                Rule::unique('users', 'email'),
            ],
            'phone' => [
                'required',
                'string',
                VietnamesePhoneNumber::validationRule(),
            ],
            'password' => [
                'required',
                'string',
                'confirmed',
                Password::min(self::MIN_PASSWORD_LENGTH)->letters()->numbers(),
            ],
        ];
    }
}
