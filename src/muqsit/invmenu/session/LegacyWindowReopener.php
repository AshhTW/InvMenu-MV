<?php

declare(strict_types=1);

namespace muqsit\invmenu\session;

use muqsit\invmenu\InvMenuHandler;
use pocketmine\network\mcpe\protocol\ProtocolInfo;
use pocketmine\scheduler\ClosureTask;
use pocketmine\scheduler\TaskHandler;
use pocketmine\utils\TextFormat;
use function defined;

final class LegacyWindowReopener{

	private ?TaskHandler $task = null;
	private ?InvMenuInfo $queued = null;
	private ?InvMenuInfo $reopening = null;

	public function __construct(readonly private PlayerSession $session){}

	public static function supportsProtocol(int $protocol) : bool{
		return
			(defined(ProtocolInfo::class . '::PROTOCOL_1_12_0') && $protocol === ProtocolInfo::PROTOCOL_1_12_0) ||
			(defined(ProtocolInfo::class . '::PROTOCOL_1_13_0') && $protocol === ProtocolInfo::PROTOCOL_1_13_0);
	}

	public function queue(InvMenuInfo $info) : void{
		if(!self::supportsProtocol($this->session->player->getNetworkSession()->getProtocolId()) || $this->session->current !== $info || $this->queued === $info){
			return;
		}
		$this->cancelQueued();
		$this->queued = $info;
		//Let the original transaction finish before closing and reopening its window.
		$this->task = InvMenuHandler::getRegistrant()->getScheduler()->scheduleTask(new ClosureTask(function() use($info) : void{
			$this->task = null;
			$this->queued = null;
			$player = $this->session->player;
			if(!$player->isConnected() || $this->session->current !== $info || $player->getCurrentWindow() !== $info->menu->getInventory()){
				return;
			}
			$this->reopening = $info;
			try{
				$player->sendTitle(
					TextFormat::GOLD . TextFormat::BOLD . "Refreshing Menu",
					TextFormat::GRAY . "Reopening for " . TextFormat::AQUA . "1.12/1.13 " . TextFormat::RED . "Don't move!",
					0, 30, 10
				);
				$player->sendActionBarMessage(TextFormat::YELLOW . "Tip: " . TextFormat::AQUA . "Shift + Left Click" . TextFormat::GRAY . " to interact without refreshing the menu.");
				$info->menu->send($player, $info->graphic_name);
			}finally{
				$this->reopening = null;
			}
		}));
	}

	public function isReopening(?InvMenuInfo $info) : bool{
		return $info !== null && $this->reopening === $info;
	}

	public function cancelQueued() : void{
		$this->task?->cancel();
		$this->task = null;
		$this->queued = null;
	}

	public function finalize() : void{
		$this->cancelQueued();
		$this->reopening = null;
	}
}
